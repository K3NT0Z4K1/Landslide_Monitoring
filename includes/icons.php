<?php
/**
 * Shared Icon Renderer Helper (PHP) & JS Single-Source-of-Truth Bridge (Phase 2).
 *
 * Usage:
 *   echo icon('sensor-temperature', 44);
 *   echo icon('status-danger', 16, ['class' => 'badge-ico']);
 *   echo icon('ui-menu', 20, ['label' => 'Open navigation menu']);
 */

if (!function_exists('sg_icon_config')) {
  function sg_icon_config(): array
  {
    static $cfg = null;
    if ($cfg === null) {
      $cfg = require __DIR__ . '/../config/icon_map.php';
    }
    return $cfg;
  }
}

if (!function_exists('sg_flat_svg_inner')) {
  /**
   * Read inner geometry from assets/img/icons-flat/*.svg with per-request caching
   * so inline <svg> inherits CSS currentColor cleanly with zero extra HTTP requests.
   */
  function sg_flat_svg_inner(string $filename): string
  {
    static $cache = [];
    if (isset($cache[$filename])) {
      return $cache[$filename];
    }
    $path = __DIR__ . '/../assets/img/icons-flat/' . basename($filename);
    if (!is_file($path)) {
      return $cache[$filename] = '';
    }
    $raw = (string)file_get_contents($path);
    if (preg_match('/<svg\b[^>]*>(.*?)<\/svg>/is', $raw, $m)) {
      return $cache[$filename] = trim($m[1]);
    }
    return $cache[$filename] = '';
  }
}

if (!function_exists('sg_icon_url')) {
  /**
   * Build a cache-busted asset URL for a 3D or flat icon from config/icon_map.php.
   */
  function sg_icon_url(string $name, int $px = 128, string $ext = 'webp', string $base = '../'): string
  {
    $cfg   = sg_icon_config();
    $entry = $cfg['icons'][$name] ?? null;
    if (!$entry || empty($entry['3d'])) {
      return '';
    }
    $base  = rtrim($base, '/') . '/';
    $ver   = rawurlencode((string)$cfg['version']);
    $px    = ($px > 128) ? 256 : 128;
    $ext   = ($ext === 'png') ? 'png' : 'webp';
    return $base . 'assets/img/3d/' . $entry['3d'] . '-' . $px . '.' . $ext . '?v=' . $ver;
  }
}

if (!function_exists('icon')) {
  /**
   * Render an icon automatically choosing:
   *  - 3D WebP (+ PNG fallback) via <picture> for $size >= min3d (32px)
   *  - Flat currentColor inline <svg> for $size < min3d (<32px) or flat-only icons
   */
  function icon(string $name, int $size = 20, array $opts = []): string
  {
    $cfg   = sg_icon_config();
    $entry = $cfg['icons'][$name] ?? null;
    if (!$entry) {
      return '';
    }

    $base       = rtrim($opts['base'] ?? '../', '/') . '/';
    $extraClass = trim((string)($opts['class'] ?? ''));
    $idAttr     = !empty($opts['id']) ? ' id="' . htmlspecialchars((string)$opts['id'], ENT_QUOTES, 'UTF-8') . '"' : '';
    $imgIdAttr  = !empty($opts['img_id']) ? ' id="' . htmlspecialchars((string)$opts['img_id'], ENT_QUOTES, 'UTF-8') . '"' : '';
    $label      = trim((string)($opts['label'] ?? ''));
    $lazy       = !empty($opts['lazy']);
    $priority   = trim((string)($opts['fetchpriority'] ?? ''));
    $ver        = rawurlencode((string)$cfg['version']);
    $min3d      = (int)($entry['min3d'] ?? $cfg['min3d'] ?? 32);

    $use3d = ($size >= $min3d) && !empty($entry['3d']);
    if ($use3d) {
      $prefix = $base . 'assets/img/3d/' . $entry['3d'];
      if ($size <= 64) {
        $webpSrcset = htmlspecialchars($prefix . '-128.webp?v=' . $ver . ' 1x, ' . $prefix . '-256.webp?v=' . $ver . ' 2x', ENT_QUOTES, 'UTF-8');
        $pngSrc     = htmlspecialchars($prefix . '-128.png?v=' . $ver, ENT_QUOTES, 'UTF-8');
        $pngSrcset  = htmlspecialchars($prefix . '-128.png?v=' . $ver . ' 1x, ' . $prefix . '-256.png?v=' . $ver . ' 2x', ENT_QUOTES, 'UTF-8');
      } else {
        $webpSrcset = htmlspecialchars($prefix . '-256.webp?v=' . $ver, ENT_QUOTES, 'UTF-8');
        $pngSrc     = htmlspecialchars($prefix . '-256.png?v=' . $ver, ENT_QUOTES, 'UTF-8');
        $pngSrcset  = htmlspecialchars($prefix . '-256.png?v=' . $ver, ENT_QUOTES, 'UTF-8');
      }

      $picClass = htmlspecialchars('sg-icon sg-icon--3d' . ($extraClass !== '' ? ' ' . $extraClass : ''), ENT_QUOTES, 'UTF-8');
      $a11y     = ($label !== '')
        ? ' alt="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '"'
        : ' alt="" aria-hidden="true"';
      $loadAttr = $lazy ? ' loading="lazy"' : '';
      $prioAttr = ($priority === 'high' || $priority === 'low') ? ' fetchpriority="' . $priority . '"' : '';

      return '<picture class="' . $picClass . '"' . $idAttr . '>'
        . '<source type="image/webp" srcset="' . $webpSrcset . '">'
        . '<img' . $imgIdAttr . ' src="' . $pngSrc . '" srcset="' . $pngSrcset . '"'
        . ' width="' . $size . '" height="' . $size . '"'
        . $a11y . $loadAttr . $prioAttr . ' decoding="async">'
        . '</picture>';
    }

    if (empty($entry['flat'])) {
      return '';
    }

    $inner    = sg_flat_svg_inner($entry['flat']);
    $svgClass = htmlspecialchars('sg-icon sg-icon--flat' . ($extraClass !== '' ? ' ' . $extraClass : ''), ENT_QUOTES, 'UTF-8');
    $a11y     = ($label !== '')
      ? ' role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '"'
      : ' aria-hidden="true"';

    return '<svg class="' . $svgClass . '"' . $idAttr . ' width="' . $size . '" height="' . $size . '"'
      . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
      . ' stroke-linecap="round" stroke-linejoin="round"' . $a11y . '>'
      . $inner
      . '</svg>';
  }
}

if (!function_exists('sg_render_icon_cfg_script')) {
  /**
   * Output window.SG_ICON_CFG JSON generated strictly from config/icon_map.php and
   * assets/img/icons-flat/*.svg so JS sgIcon() has zero hardcoded paths.
   */
  function sg_render_icon_cfg_script(string $base = '../'): string
  {
    $cfg  = sg_icon_config();
    $flat = [];
    foreach ($cfg['icons'] as $entry) {
      if (!empty($entry['flat']) && !isset($flat[$entry['flat']])) {
        $flat[$entry['flat']] = sg_flat_svg_inner($entry['flat']);
      }
    }
    $payload = [
      'base'  => rtrim($base, '/') . '/',
      'v'     => (string)$cfg['version'],
      'min3d' => (int)$cfg['min3d'],
      'icons' => $cfg['icons'],
      'flat'  => $flat,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return '<script>window.SG_ICON_CFG = ' . $json . ';</script>';
  }
}

/* Eagerly initialize SG_ICON_VERSION and cache icon map once per request */
sg_icon_config();
