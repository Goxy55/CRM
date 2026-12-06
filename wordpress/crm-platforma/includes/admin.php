<?php
/**
 * Stranica u WordPress administraciji (Podešavanja → CRM platforma): link ka
 * aplikaciji, ključevi za JMBG, vraćanje administratorskog pristupa i
 * ponašanje pri brisanju plugina.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

const DELETE_DATA_OPTION = 'crm_platforma_delete_data_on_uninstall';

function hook_admin(): void
{
    add_action('admin_menu', static function () {
        add_options_page('CRM platforma', 'CRM platforma', 'manage_options', 'crm-platforma', __NAMESPACE__ . '\\admin_screen');
    });
    add_filter('plugin_action_links_' . plugin_basename(CRM_PLATFORMA_FILE), static function ($links) {
        array_unshift($links, '<a href="' . esc_url(url()) . '">' . esc_html__('Otvori CRM', 'crm-platforma') . '</a>',
            '<a href="' . esc_url(admin_url('options-general.php?page=crm-platforma')) . '">' . esc_html__('Podešavanja', 'crm-platforma') . '</a>');
        return $links;
    });
    add_action('admin_post_crm_platforma_admin', __NAMESPACE__ . '\\admin_screen_post');
}

function admin_screen_post(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Nemate dozvolu.', 'crm-platforma'), 403);
    }
    check_admin_referer('crm_platforma_admin');
    $action = sanitize_key($_POST['do'] ?? '');
    if ($action === 'grant_admin') {
        grant_admin(get_current_user_id(), 'Administrator sajta dodelio sebi ulogu administratora CRM-a (WordPress administracija)');
    } elseif ($action === 'delete_data') {
        update_option(DELETE_DATA_OPTION, !empty($_POST['delete_data']) ? 1 : 0, false);
    }
    wp_safe_redirect(admin_url('options-general.php?page=crm-platforma&updated=1'));
    exit;
}

function admin_screen(): void
{
    $member = row('SELECT role, status FROM ' . table('members') . ' WHERE user_id = ?', [get_current_user_id()]);
    $sample = bin2hex(random_bytes(32));
    $sample2 = bin2hex(random_bytes(32));
    ?>
    <div class="wrap">
      <h1>CRM platforma</h1>
      <?php if (!empty($_GET['updated'])) : ?><div class="notice notice-success"><p><?php esc_html_e('Sačuvano.', 'crm-platforma'); ?></p></div><?php endif; ?>
      <p><?php esc_html_e('Aplikacija radi na adresi:', 'crm-platforma'); ?> <a href="<?php echo esc_url(url()); ?>"><strong><?php echo esc_html(url()); ?></strong></a></p>
      <?php if (get_option('permalink_structure') === '') : ?>
        <div class="notice notice-warning inline"><p><?php esc_html_e('Stalne veze su podešene na „Obično“, pa CRM radi preko adrese sa parametrima. Za kraću adresu /crm izaberite drugi oblik u Podešavanja → Stalne veze.', 'crm-platforma'); ?></p></div>
      <?php endif; ?>

      <h2><?php esc_html_e('Vaš pristup', 'crm-platforma'); ?></h2>
      <?php if ($member && $member['role'] === 'admin' && $member['status'] === 'active') : ?>
        <p><?php esc_html_e('Vi ste administrator CRM-a.', 'crm-platforma'); ?></p>
      <?php else : ?>
        <p><?php esc_html_e('Niste aktivan administrator CRM-a. Kao administrator sajta možete sebi dodeliti tu ulogu (radnja se evidentira).', 'crm-platforma'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <?php wp_nonce_field('crm_platforma_admin'); ?>
          <input type="hidden" name="action" value="crm_platforma_admin"><input type="hidden" name="do" value="grant_admin">
          <?php submit_button(__('Dodeli mi ulogu administratora CRM-a', 'crm-platforma'), 'secondary', 'submit', false); ?>
        </form>
      <?php endif; ?>

      <h2><?php esc_html_e('JMBG', 'crm-platforma'); ?></h2>
      <?php if (jmbg_enabled()) : ?>
        <p><?php esc_html_e('Ključevi za JMBG su podešeni. Ne menjajte ih: sa drugim ključem upisani JMBG-ovi se više ne mogu pročitati. Čuvajte ih i van servera.', 'crm-platforma'); ?></p>
      <?php else : ?>
        <p><?php esc_html_e('Unos JMBG-a je isključen dok se ne podese ključevi. Ako firma ima pravni osnov za obradu JMBG-a, dodajte u wp-config.php (iznad reda „That\'s all, stop editing“) ova dva reda. Vrednosti su upravo nasumično napravljene; sačuvajte ih i na sigurnom mestu van servera.', 'crm-platforma'); ?></p>
        <pre style="background:#fff;padding:12px;border:1px solid #ccd0d4;overflow:auto">define('CRM_JMBG_ENCRYPTION_KEY', '<?php echo esc_html($sample); ?>');
define('CRM_JMBG_INDEX_KEY', '<?php echo esc_html($sample2); ?>');</pre>
      <?php endif; ?>

      <h2><?php esc_html_e('Brisanje plugina', 'crm-platforma'); ?></h2>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('crm_platforma_admin'); ?>
        <input type="hidden" name="action" value="crm_platforma_admin"><input type="hidden" name="do" value="delete_data">
        <label><input type="checkbox" name="delete_data" value="1" <?php checked((int) get_option(DELETE_DATA_OPTION, 0), 1); ?>>
          <?php esc_html_e('Pri brisanju plugina trajno obriši i sve CRM podatke (klijente, saradnje, evidenciju).', 'crm-platforma'); ?></label>
        <p class="description"><?php esc_html_e('Podrazumevano isključeno: deaktivacija ili brisanje plugina ne briše podatke.', 'crm-platforma'); ?></p>
        <?php submit_button(__('Sačuvaj', 'crm-platforma'), 'secondary', 'submit', false); ?>
      </form>
    </div>
    <?php
}
