<?php
declare(strict_types=1);
namespace PageSathi\UnifiedElements;

if (!defined('ABSPATH')) { exit; }

/** Only the ps-map factory selects this subclass; ordinary google_maps is untouched. */
final class Map_Content extends \PageSathi\Widget_Google_Maps
{
    public static function projectControls(array $controls): array
    {
        if (isset($controls['zoom']['range']['px'])) { $controls['zoom']['range']['px']['max'] = 21; }
        return $controls;
    }

    public function get_controls($control_id = null)
    {
        $controls = parent::get_controls($control_id);
        if ($control_id !== null) {
            return $control_id === 'zoom' && is_array($controls)
                ? self::projectControls(['zoom' => $controls])['zoom'] : $controls;
        }
        return is_array($controls) ? self::projectControls($controls) : $controls;
    }

    public static function normalizedZoom($value): int
    {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value <= 0) { return 10; }
        // Match Atomic provider Twig: positive fractions below one intentionally floor to zero.
        return (int)min(floor((float)$value), 21);
    }

    protected function render()
    {
        // Native resolution still executes dynamic tags/global/default/control filtering.
        // This is a display-only copy, never a settings/attachment/option write.
        $settings = $this->get_settings_for_display();
        $address = trim((string)($settings['address'] ?? ''));
        if ($address === '') { return; }
        $zoom = self::normalizedZoom($settings['zoom']['size'] ?? null);
        $api_key = trim((string)get_option('pagesathi_google_maps_api_key', ''));
        // Same two native provider paths; no global provider hook or URL postprocessing.
        $params = [rawurlencode($address), $zoom];
        if ($api_key !== '') {
            $params[] = rawurlencode($api_key);
            $url = 'https://www.google.com/maps/embed/v1/place?key=%3$s&q=%1$s&amp;zoom=%2$d';
        } else {
            $url = 'https://maps.google.com/maps?q=%1$s&amp;t=m&amp;z=%2$d&amp;output=embed&amp;iwloc=near';
        }
        ?>
        <div class="pagesathi-custom-embed">
            <iframe loading="lazy"
                    src="<?php echo esc_url(vsprintf($url, $params)); ?>"
                    title="<?php echo esc_attr($address); ?>"
                    aria-label="<?php echo esc_attr($address); ?>"<?php if ($api_key !== '') : ?> allowfullscreen<?php endif; ?>
            ></iframe>
        </div>
        <?php
    }
}
