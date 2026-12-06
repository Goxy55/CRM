<?php
namespace CrmPlatforma;

defined('ABSPATH') || exit;
/** Skrivena polja za GET formulare kada sajt nema „lepe“ adrese. @var string $route */
if (get_option('permalink_structure') === '') : ?>
  <input type="hidden" name="crm_app" value="1"><input type="hidden" name="crm_route" value="<?php echo a($route); ?>">
<?php endif;
