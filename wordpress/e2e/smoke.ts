import assert from "node:assert/strict";
import { spawn, spawnSync } from "node:child_process";
import { mkdtempSync, readdirSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { chromium, type Page } from "playwright";

/**
 * Provera WordPress plugina u pravom pregledaču: WordPress + plugin na
 * ugrađenom PHP serveru, prazna baza WP_E2E_DB_NAME (podrazumevano wp_e2e).
 *   WP_DIR=/putanja/do/wordpressa npx tsx wordpress/e2e/smoke.ts
 */
const here = path.dirname(new URL(import.meta.url).pathname);
const PORT = Number(process.env.E2E_PORT || 8090);
const BASE = `http://localhost:${PORT}`;
const ADMIN_PASSWORD = "Admin-lozinka-12345";
const PASSWORD = "E2E-lozinka-12345";
const mailDir = mkdtempSync(path.join(tmpdir(), "crm-e2e-mail-"));
const env = {
  ...process.env,
  WP_DB_NAME: process.env.WP_E2E_DB_NAME || "wp_e2e",
  WP_HOME: BASE,
  WP_ADMIN_PASSWORD: ADMIN_PASSWORD,
  CRM_MAIL_DIR: mailDir,
};
if (!env.WP_DIR) throw new Error("Postavite WP_DIR.");
const screens = path.join(here, "../../docs/screens");

const steps: string[] = [];
const ok = (name: string) => {
  steps.push(name);
  console.log(`  ✓ ${name}`);
};
const crm = (p = "") => `${BASE}/crm/${p ? p.replace(/\/?$/, "/") : ""}`;
const noHorizontalScroll = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);

async function login(page: Page, email: string, password = PASSWORD) {
  await page.goto(crm("prijava"));
  await page.getByLabel("Email adresa").fill(email);
  await page.getByLabel("Lozinka").fill(password);
  await page.getByRole("button", { name: "Prijavi se" }).click();
  await page.waitForURL((u) => !u.pathname.startsWith("/crm/prijava"));
}

async function main() {
  const install = spawnSync("php", [path.join(here, "../dev/install.php")], { env, encoding: "utf8" });
  if (install.status !== 0) throw new Error(install.stderr || install.stdout);
  const server = spawn("php", ["-S", `localhost:${PORT}`, "-t", env.WP_DIR!, path.join(here, "../dev/router.php")], { env, stdio: ["ignore", "pipe", "pipe"] });
  let log = "";
  server.stdout.on("data", (d) => (log += d));
  server.stderr.on("data", (d) => (log += d));
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
  try {
    for (let i = 0; i < 40; i++) {
      try {
        if ((await fetch(crm("prijava"))).ok) break;
      } catch {}
      await new Promise((r) => setTimeout(r, 250));
    }
    const desktop = await browser.newContext({ viewport: { width: 1360, height: 900 }, deviceScaleFactor: 2 });
    const page = await desktop.newPage();
    const errors: string[] = [];
    page.on("pageerror", (e) => errors.push(e.message));
    page.on("dialog", (d) => d.accept());

    // --- Pristup bez prijave, zaglavlja, CSRF
    const res = await page.goto(crm("klijenti"));
    assert.match(page.url(), /\/crm\/prijava\/\?next=/);
    assert.equal(res!.headers()["x-frame-options"], "DENY");
    assert.match(res!.headers()["cache-control"] ?? "", /no-store|no-cache/);
    const forged = await fetch(crm("prijava"), { method: "POST", body: new URLSearchParams({ email: "wpadmin@example.test", password: ADMIN_PASSWORD }), redirect: "manual" });
    assert.equal(forged.status, 403);
    ok("bez prijave nema pristupa; obrazac bez zaštitnog tokena (CSRF) se odbija");

    await page.goto(crm("prijava"));
    await page.getByLabel("Email adresa").fill("wpadmin@example.test");
    await page.getByLabel("Lozinka").fill("pogresna-lozinka-1");
    await page.getByRole("button", { name: "Prijavi se" }).click();
    await page.getByText("Pogrešna email adresa ili lozinka.").waitFor();
    await login(page, "wpadmin@example.test", ADMIN_PASSWORD);
    await page.getByRole("heading", { name: "Početna" }).waitFor();
    await page.getByText("Još nema klijenata").waitFor();
    ok("administrator sajta koji je aktivirao plugin ulazi kao administrator CRM-a");

    // --- Katalog usluga
    await page.goto(crm("administracija") + "?tab=usluge");
    for (const name of ["Knjigovodstvo", "IPARD projekti"]) {
      await page.locator("summary", { hasText: "Dodaj uslugu" }).click();
      await page.getByLabel("Naziv usluge").first().fill(name);
      await page.locator("details[open] form").getByRole("button", { name: "Sačuvaj" }).click();
      await page.locator(`tr[data-service="${name}"]`).waitFor();
    }
    await page.locator('tr[data-service="IPARD projekti"]').getByRole("button", { name: "Deaktiviraj" }).click();
    await page.locator('tr[data-service="IPARD projekti"]', { hasText: "Deaktivirana" }).waitFor();
    ok("administrator uređuje katalog usluga");

    // --- Klijenti
    await page.goto(crm("klijenti/novi"));
    await page.getByLabel("Tip klijenta").selectOption("company");
    assert.equal(await page.getByLabel("Ime", { exact: true }).isVisible(), false);
    await page.getByRole("button", { name: "Sačuvaj" }).click();
    await page.getByText("Unesite naziv.").waitFor();
    await page.getByLabel("Naziv firme / radnje").fill("E2E Mlin d.o.o.");
    await page.getByLabel("PIB").fill("900000017");
    await page.getByLabel("Telefon").fill("022 555 010");
    await page.getByLabel("Opština").fill("Ruma");
    await page.getByLabel("Status klijenta").selectOption("active");
    await page.getByRole("button", { name: "Sačuvaj" }).click();
    await page.waitForURL(/\/crm\/klijenti\/\d+\/$/);
    const mlinUrl = page.url();
    await page.getByRole("heading", { name: "E2E Mlin d.o.o." }).waitFor();
    await page.getByText("Klijent je dodat.").waitFor();
    ok("provera formulara, prikaz samo polja izabranog tipa i kreiranje klijenta");

    await page.goto(crm("klijenti/novi"));
    await page.getByLabel("Tip klijenta").selectOption("company");
    await page.getByLabel("Naziv firme / radnje").fill("E2E Kopija");
    await page.getByLabel("PIB").fill("900000017");
    await page.getByRole("button", { name: "Sačuvaj" }).click();
    await page.getByText("Klijent sa istim identifikatorom već postoji").waitFor();
    await page.getByLabel("PIB").fill("");
    await page.getByLabel("Telefon").fill("022/555-010");
    await page.getByRole("button", { name: "Sačuvaj", exact: true }).click();
    await page.getByText("Mogući duplikati").waitFor();
    await page.getByRole("button", { name: "Ipak sačuvaj" }).click();
    await page.waitForURL(/\/crm\/klijenti\/\d+\/$/);
    ok("duplikat PIB-a se blokira, isti telefon daje upozorenje uz mogućnost potvrde");

    await page.goto(crm("klijenti/novi"));
    await page.getByLabel("Tip klijenta").selectOption("farm");
    await page.getByLabel("Ime", { exact: true }).fill("Petar");
    await page.getByLabel("Prezime").fill("Probić");
    await page.getByLabel("Broj poljoprivrednog gazdinstva (BPG)").fill("700000000011");
    await page.getByLabel("Ratarstvo").check();
    await page.getByLabel("Stočarstvo").check();
    await page.getByLabel("Primarna proizvodnja").selectOption({ label: "Stočarstvo" });
    await page.getByRole("button", { name: "Sačuvaj" }).click();
    await page.waitForURL(/\/crm\/klijenti\/\d+\/$/);
    await page.getByText("Stočarstvo · primarna").waitFor();
    await page.getByRole("link", { name: "Izmeni" }).click();
    await page.getByLabel("Opština").fill("Šid");
    await page.getByRole("button", { name: "Sačuvaj" }).click();
    await page.waitForURL(/\/crm\/klijenti\/\d+\/$/);
    await page.getByLabel("Promena statusa").selectOption("contacted");
    await page.getByText("Status je promenjen.").waitFor();
    await page.getByRole("link", { name: "Aktivnosti" }).click();
    await page.getByText("Izmenjeni podaci klijenta: opština").waitFor();
    await page.getByText("Status klijenta: Potencijalni → Kontaktiran").waitFor();
    await page.getByRole("link", { name: "Dokumentacija" }).click();
    await page.getByText("Dokumentacija je planirana za narednu fazu").waitFor();
    assert.equal(await page.locator("input[type=file]").count(), 0);
    ok("gazdinstvo sa više proizvodnji, izmena, brza promena statusa i istorija aktivnosti");

    // --- Saradnje
    await page.goto(mlinUrl + "?tab=saradnje");
    await page.getByRole("link", { name: "+ Nova saradnja" }).click();
    assert.equal(await page.getByLabel("Vrsta usluge").locator("option", { hasText: "IPARD" }).count(), 0);
    await page.getByLabel("Vrsta usluge").selectOption({ label: "Knjigovodstvo" });
    await page.getByLabel("Naziv saradnje").fill("Knjigovodstvo 2026");
    await page.getByLabel("Status saradnje").selectOption("in_progress");
    await page.getByLabel("Ugovorena vrednost").fill("360000,50");
    await page.getByRole("button", { name: "Sačuvaj" }).click();
    await page.waitForURL(/tab=saradnje/);
    await page.getByText("360.000,50 RSD").waitFor();
    ok("saradnja vezana za klijenta i aktivnu uslugu, sa tačnim iznosom");

    // --- Početna i pretraga
    await page.goto(crm());
    const kpi = (label: string) => page.locator(`[data-kpi="${label}"] [data-kpi-value]`).textContent();
    assert.equal(await kpi("Ukupno klijenata"), "3");
    assert.equal(await kpi("Aktivni klijenti"), "1");
    assert.equal(await kpi("Novi klijenti ovog meseca"), "3");
    assert.equal(await kpi("Aktivne saradnje"), "1");
    await page.screenshot({ path: path.join(screens, "wp-pocetna-desktop.png") });
    await page.getByLabel("Pretraga klijenata").fill("900000017");
    await page.getByRole("button", { name: "Pretraži" }).click();
    await page.waitForURL(/\/crm\/klijenti\/\?q=900000017/);
    assert.equal(await page.locator("tbody tr").count(), 1);
    await page.goto(crm("klijenti") + "?q=sto%C4%8Darstvo");
    await page.getByRole("link", { name: "Petar Probić" }).waitFor();
    await page.goto(crm("klijenti"));
    await page.getByRole("button", { name: /Klijent/ }).click();
    assert.equal(await page.locator("tbody tr").first().locator("td").first().textContent(), "E2E Kopija");
    await page.getByRole("button", { name: /Klijent/ }).click();
    assert.equal(await page.locator("tbody tr").first().locator("td").first().textContent(), "Petar Probić");
    ok("pokazatelji iz baze, pretraga po PIB-u i vrsti proizvodnje, sortiranje tabele");

    // --- Uvoz
    await page.goto(crm("klijenti/uvoz"));
    const csv = "Naziv firme;PIB;Ime;Prezime;Opština;Status\nE2E Uvezena d.o.o.;900000025;;;Sombor;Aktivan\n;;Mira;Uvozić;Sombor;\nE2E Duplikat;900000017;;;;\n;;Bez prezimena;;;\n";
    await page.getByLabel("Datoteka").setInputFiles({ name: "klijenti.csv", mimeType: "text/csv", buffer: Buffer.from(csv) });
    await page.getByRole("button", { name: "Nastavi" }).click();
    await page.getByText("Pronađeno 4 redova i 6 kolona").waitFor();
    await page.getByRole("button", { name: "Proveri podatke" }).click();
    await page.getByText("PIB: klijent već postoji").waitFor();
    await page.getByRole("button", { name: "Uvezi klijente" }).click();
    await page.getByText("Uvezeno klijenata: 2").waitFor();
    await page.getByText("Odbijeno redova: 2").waitFor();
    ok("uvoz iz CSV-a: mapiranje, pregled, potvrda i izveštaj o odbijenim redovima");

    // --- Izveštaji i izvoz
    await page.goto(crm("izvestaji") + "?report=by_municipality");
    await page.getByRole("img", { name: /Grafikon/ }).waitFor();
    await page.locator("tbody tr", { hasText: "Sombor" }).getByText("2").waitFor();
    await page.screenshot({ path: path.join(screens, "wp-izvestaji-desktop.png"), fullPage: true });
    for (const [label, type, magic] of [["Excel", "spreadsheetml", "PK"], ["PDF", "application/pdf", "%PDF"]] as const) {
      const href = await page.getByRole("link", { name: label, exact: true }).getAttribute("href");
      const file = await page.request.get(href!);
      assert.equal(file.status(), 200);
      assert.ok(file.headers()["content-type"].includes(type));
      assert.ok((await file.body()).subarray(0, 4).toString().startsWith(magic));
    }
    await page.goto(crm("administracija") + "?tab=aktivnosti");
    await page.getByText("Izvezen izveštaj „Klijenti po opštinama“ (PDF)").waitFor();
    await page.getByText("Uvoz klijenata: uvezeno 2, odbijeno 2").waitFor();
    ok("izveštaj sa grafikonom, izvoz u Excel i PDF, trag u evidenciji");

    // --- Pozivnica za korisnika samo sa pregledom
    await page.goto(crm("administracija"));
    await page.locator("#invite-first").fill("Vera");
    await page.locator("#invite-last").fill("Pregledić");
    await page.locator("#invite-email").fill("pregled@e2e.test");
    await page.locator("#invite-can_create").uncheck();
    await page.locator("#invite-can_edit").uncheck();
    await page.getByRole("button", { name: "Pošalji pozivnicu" }).click();
    const inviteLink = (await page.locator("[data-invite-link]").textContent())!.trim();
    const mail = readdirSync(mailDir).map((f) => JSON.parse(readFileSync(path.join(mailDir, f), "utf8")));
    assert.ok(mail.some((m) => m.to === "pregled@e2e.test" && m.message.includes(inviteLink)));
    const viewerContext = await browser.newContext({ viewport: { width: 1360, height: 900 } });
    const viewer = await viewerContext.newPage();
    viewer.on("dialog", (d) => d.accept());
    await viewer.goto(inviteLink);
    await viewer.getByLabel("Nova lozinka").fill(PASSWORD);
    await viewer.getByLabel("Ponovite lozinku").fill(PASSWORD);
    await viewer.getByRole("button", { name: "Aktiviraj nalog" }).click();
    await viewer.getByText("Nalog je aktiviran").waitFor();
    await viewer.goto(inviteLink);
    await viewer.getByText("Pozivnica nije važeća").waitFor();
    await login(viewer, "pregled@e2e.test");
    assert.equal(await viewer.getByRole("link", { name: "Administracija" }).count(), 0);
    assert.equal(await viewer.getByRole("link", { name: /Novi klijent/ }).count(), 0);
    await viewer.goto(crm("administracija"));
    await viewer.getByText("Ova radnja je dostupna samo administratoru.").waitFor();
    await viewer.goto(crm("klijenti/novi"));
    await viewer.getByText("Nemate dozvolu za unos podataka.").waitFor();
    await viewer.goto(mlinUrl);
    await viewer.getByRole("heading", { name: "E2E Mlin d.o.o." }).waitFor();
    assert.equal(await viewer.getByRole("link", { name: "Izmeni" }).count(), 0);
    await viewer.goto(crm("izvestaji"));
    assert.equal(await viewer.getByRole("link", { name: "Excel", exact: true }).count(), 0);
    await viewer.goto(`${BASE}/wp-admin/`);
    assert.match(viewer.url(), /\/crm\/$/);
    await viewerContext.close();
    ok("pozivnica emailom; korisnik samo sa pregledom ne unosi, ne menja, ne izvozi i ne ulazi u WordPress administraciju");

    // --- Prijava testera preko linka i odobrenje
    await page.goto(crm("administracija"));
    await page.getByRole("button", { name: "Uključi link za prijavu" }).click();
    const signupLink = (await page.locator("[data-signup-link]").textContent())!.trim();
    const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
    const tester = await phone.newPage();
    await tester.goto(signupLink);
    assert.ok(await noHorizontalScroll(tester));
    await tester.getByLabel("Ime", { exact: true }).fill("Tea");
    await tester.getByLabel("Prezime").fill("Testerović");
    await tester.getByLabel("Email adresa").fill("tester@e2e.test");
    await tester.getByLabel("Lozinka", { exact: true }).fill(PASSWORD);
    await tester.getByLabel("Ponovite lozinku").fill(PASSWORD);
    await tester.screenshot({ path: path.join(screens, "wp-prijava-testera-telefon.png") });
    await tester.getByRole("button", { name: "Pošalji zahtev" }).click();
    await tester.getByText("Zahtev je poslat").waitFor();
    await login(tester, "tester@e2e.test");
    await tester.waitForURL(/\/crm\/bez-pristupa\//);
    await tester.getByText("Zahtev čeka odobrenje").waitFor();
    await page.goto(crm());
    await page.getByText("Jedan zahtev za pristup čeka odobrenje").waitFor();
    await page.getByRole("link", { name: "Pregledaj zahteve" }).click();
    const request = page.locator('[data-request="tester@e2e.test"]');
    await request.getByLabel("Izmena").uncheck();
    await page.screenshot({ path: path.join(screens, "wp-administracija.png") });
    await request.getByRole("button", { name: "Odobri" }).click();
    await page.getByText("Pristup je odobren: Tea Testerović.").waitFor();
    await tester.goto(crm());
    await tester.getByRole("heading", { name: "Početna" }).waitFor();
    await tester.goto(mlinUrl);
    assert.equal(await tester.getByRole("link", { name: "Izmeni" }).count(), 0);
    await page.goto(crm("administracija"));
    await page.getByRole("button", { name: "Isključi link za prijavu" }).click();
    await page.getByRole("button", { name: "Uključi link za prijavu" }).waitFor();
    await tester.goto(signupLink);
    await tester.getByText("Link nije važeći").waitFor();
    ok("tester se prijavljuje preko linka, čeka odobrenje i dobija dodeljene dozvole; isključen link ne važi");

    // --- Telefon
    await login(tester, "wpadmin@example.test", ADMIN_PASSWORD).catch(() => undefined);
    const mobile = await (await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true })).newPage();
    await login(mobile, "wpadmin@example.test", ADMIN_PASSWORD);
    for (const p of ["", "klijenti", mlinUrl.replace(crm(), ""), "saradnje", "izvestaji", "administracija", "podesavanja", "klijenti/novi", "klijenti/uvoz"]) {
      await mobile.goto(crm(p));
      await mobile.locator("h1").first().waitFor();
      assert.ok(await noHorizontalScroll(mobile), `vodoravni skrol na /crm/${p}`);
    }
    await mobile.goto(crm());
    await mobile.screenshot({ path: path.join(screens, "wp-pocetna-telefon.png") });
    await mobile.getByRole("button", { name: "Meni" }).click();
    await mobile.getByRole("link", { name: "Klijenti" }).click();
    await mobile.waitForURL(/\/crm\/klijenti\/$/);
    ok("telefon (390 px): sve stranice bez vodoravnog skrola, meni radi");

    // --- WordPress korisnik bez CRM pristupa i odjava
    spawnSync("php", ["-r", `define('WP_USE_THEMES', false); require getenv('WP_DIR').'/wp-load.php'; wp_insert_user(['user_login'=>'pretplatnik','user_email'=>'pretplatnik@e2e.test','user_pass'=>'${PASSWORD}','role'=>'subscriber']);`], { env });
    const outsider = await (await browser.newContext()).newPage();
    await login(outsider, "pretplatnik@e2e.test");
    await outsider.waitForURL(/\/crm\/bez-pristupa\//);
    await outsider.getByText("Nemate aktivan pristup").waitFor();
    await page.goto(crm("podesavanja"));
    await page.getByRole("button", { name: "Odjavi se" }).click();
    await page.waitForURL(/\/crm\/prijava\//);
    await page.goto(crm("klijenti"));
    assert.match(page.url(), /\/crm\/prijava\//);
    ok("WordPress korisnik bez članstva nema pristup CRM-u; odjava zatvara sesiju");

    // Sajt bez „lepih“ adresa (Podešavanja → Stalne veze → Obično): CRM radi preko parametara.
    spawnSync("php", ["-r", `define('WP_USE_THEMES', false); require getenv('WP_DIR').'/wp-load.php'; update_option('permalink_structure', ''); flush_rewrite_rules();`], { env });
    await page.goto(`${BASE}/?crm_app=1&crm_route=klijenti`);
    assert.match(page.url(), /crm_route=prijava/);
    await page.getByLabel("Email adresa").fill("wpadmin@example.test");
    await page.getByLabel("Lozinka").fill(ADMIN_PASSWORD);
    await page.getByRole("button", { name: "Prijavi se" }).click();
    await page.waitForURL(/crm_route=klijenti/);
    await page.getByRole("heading", { name: "Klijenti" }).waitFor();
    await page.getByRole("link", { name: "E2E Mlin d.o.o." }).click();
    await page.waitForURL(/crm_route=klijenti%2F\d+/);
    await page.getByRole("heading", { name: "E2E Mlin d.o.o." }).waitFor();
    await page.getByLabel("Promena statusa").selectOption("negotiation");
    await page.getByText("Status je promenjen.").waitFor();
    await page.goto(`${BASE}/?crm_app=1&crm_route=klijenti&q=Mlin`);
    assert.equal(await page.locator("tbody tr").count(), 1);
    ok("radi i bez „lepih“ adresa (Stalne veze: Obično)");

    assert.deepEqual(errors, [], "greške u pregledaču");
    if (process.env.WP_DEBUG_LOG) {
      const debug = readFileSync(process.env.WP_DEBUG_LOG, "utf8").split("\n").filter((l) => l.includes("crm-platforma"));
      assert.deepEqual(debug, [], "PHP upozorenja iz plugina");
    }
    assert.ok(!/Fatal error|Warning:|Notice:|Deprecated:/.test(log), "PHP upozorenja u logu servera:\n" + log.slice(-2000));
    console.log(`\nWordPress E2E: ${steps.length} provera uspešno.`);
  } catch (e) {
    console.error("\nServer log (kraj):\n" + log.slice(-2000));
    throw e;
  } finally {
    await browser.close();
    server.kill("SIGTERM");
  }
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
