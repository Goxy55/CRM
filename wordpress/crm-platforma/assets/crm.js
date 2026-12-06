/* CRM platforma: ponašanje interfejsa. Sve radi i bez JavaScript-a, osim sortiranja tabela. */
(function () {
  "use strict";
  const $$ = (selector, root) => Array.from((root || document).querySelectorAll(selector));

  // Meni na telefonu.
  const toggle = document.querySelector("[data-menu-toggle]");
  const menu = document.getElementById("glavni-meni");
  if (toggle && menu) {
    toggle.addEventListener("click", () => {
      const open = menu.classList.toggle("hidden") === false;
      toggle.setAttribute("aria-expanded", String(open));
    });
  }

  // Formular klijenta: prikazuju se samo polja koja pripadaju izabranom tipu.
  $$("[data-client-form]").forEach((form) => {
    const type = form.querySelector("[data-client-type]");
    const agri = form.querySelector("[data-agricultural]");
    const agriFields = form.querySelector("[data-agricultural-fields]");
    const update = () => {
      const t = type.value;
      $$("[data-show-for]", form).forEach((el) => (el.hidden = !el.dataset.showFor.split(" ").includes(t)));
      $$("[data-hide-for]", form).forEach((el) => (el.hidden = el.dataset.hideFor.split(" ").includes(t)));
      if (agriFields) agriFields.hidden = !(t === "farm" || (agri && agri.checked));
    };
    type.addEventListener("change", update);
    if (agri) agri.addEventListener("change", update);
    update();
  });

  // Uloga administratora podrazumeva pregled, unos, izmenu i izvoz.
  $$("[data-access]").forEach((box) => {
    const role = box.querySelector("[data-role]");
    const update = () => {
      $$("[data-implied]", box).forEach((cb) => {
        if (role.value === "admin") {
          if (cb.dataset.before === undefined) cb.dataset.before = String(cb.checked);
          cb.checked = true;
          cb.disabled = true;
        } else if (cb.disabled) {
          cb.disabled = false;
          cb.checked = cb.dataset.before === "true";
          delete cb.dataset.before;
        }
      });
    };
    role.addEventListener("change", update);
    update();
  });

  // Potvrde rizičnih radnji.
  document.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-confirm]");
    if (button && !window.confirm(button.dataset.confirm)) event.preventDefault();
  });
  document.addEventListener("submit", (event) => {
    const form = event.target;
    const submitter = event.submitter;
    if (!form.dataset.confirm || form.hasAttribute("data-autosubmit-form")) return;
    if (submitter && (submitter.hasAttribute("data-no-confirm") || submitter.hasAttribute("data-confirm"))) return;
    if (form.dataset.confirmSelect) {
      const select = form.querySelector(`[name="${form.dataset.confirmSelect}"]`);
      if (!select || select.value !== form.dataset.confirmValue) return;
    }
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  });

  // Brza promena statusa: šalje se odmah, uz potvrdu za arhiviranje i otkazivanje.
  $$("select[data-autosubmit]").forEach((select) => {
    const initial = select.value;
    select.addEventListener("change", () => {
      if (select.dataset.confirmValue === select.value && !window.confirm(select.dataset.confirm)) {
        select.value = initial;
        return;
      }
      select.form.submit();
    });
  });

  // Kopiranje linka.
  $$("[data-copy]").forEach((button) => {
    button.addEventListener("click", async () => {
      try {
        await navigator.clipboard.writeText(button.dataset.copy);
        button.textContent = "Kopirano ✓";
      } catch {
        window.prompt("Kopirajte link:", button.dataset.copy);
      }
    });
  });

  // Sortiranje tabela po koloni (redovi učitane strane).
  $$("table.crm-sortable").forEach((table) => {
    $$("button[data-sort-col]", table).forEach((button) => {
      button.addEventListener("click", () => {
        const col = Number(button.dataset.sortCol);
        const th = button.closest("th");
        const asc = th.getAttribute("aria-sort") !== "ascending";
        $$("th", table).forEach((h) => h.setAttribute("aria-sort", "none"));
        th.setAttribute("aria-sort", asc ? "ascending" : "descending");
        const body = table.tBodies[0];
        const key = (row) => row.cells[col].dataset.sort ?? row.cells[col].textContent.trim();
        const rows = Array.from(body.rows).sort((a, b) => {
          const x = key(a);
          const y = key(b);
          if (x === "" && y !== "") return 1;
          if (y === "" && x !== "") return -1;
          const nx = Number(x);
          const ny = Number(y);
          const cmp = x !== "" && y !== "" && !isNaN(nx) && !isNaN(ny) ? nx - ny : x.localeCompare(y, "sr-Latn", { sensitivity: "base" });
          return asc ? cmp : -cmp;
        });
        rows.forEach((row) => body.appendChild(row));
      });
    });
  });
})();
