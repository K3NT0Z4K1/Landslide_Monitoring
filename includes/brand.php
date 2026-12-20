<?php
/**
 * Reusable SlopeGuard live-text wordmark component using 3D brand icons (Phase 3).
 *
 * Options:
 *   variant: 'horizontal' | 'stacked' | 'icon-only'
 *   theme:   'light' | 'dark' | 'navy' | 'teal' | 'cube'
 *   size:    'sm' | 'md' | 'lg'
 *   base:    relative path prefix to project root (e.g. '../' from dashboard/ or auth/)
 *   tag:     wrapper HTML tag ('div' | 'a')
 *   href:    link URL if tag === 'a'
 *   show_tagline: bool (default true)
 */
require_once __DIR__ . '/icons.php';

if (!function_exists('render_brand')) {
  function render_brand(array $opts = []): string
  {
    $variant      = $opts['variant']      ?? 'horizontal';
    $theme        = $opts['theme']        ?? 'light';
    $size         = $opts['size']         ?? 'md';
    $base         = rtrim($opts['base']   ?? '../', '/') . '/';
    $tag          = $opts['tag']          ?? 'div';
    $href         = $opts['href']         ?? '#';
    $show_tagline = $opts['show_tagline'] ?? true;
    $class        = $opts['class']        ?? '';

    $markMap = [
      'light' => 'logo-mark-teal',
      'dark'  => 'logo-mark',
      'navy'  => 'logo-mark-navy',
      'teal'  => 'logo-mark-teal',
      'cube'  => 'logo-mark-light',
    ];
    $markName = $markMap[$theme] ?? $markMap['light'];
    $pxMap    = ['sm' => 32, 'md' => 36, 'lg' => 56];
    $px       = $pxMap[$size] ?? 36;

    $classes = ['sg-brand', 'sg-brand--' . $variant];
    if ($size === 'lg') $classes[] = 'sg-brand--lg';
    if ($class)         $classes[] = $class;

    $classAttr = htmlspecialchars(implode(' ', $classes), ENT_QUOTES, 'UTF-8');
    $openTag   = ($tag === 'a')
      ? '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" class="' . $classAttr . '">'
      : '<div class="' . $classAttr . '">';
    $closeTag  = ($tag === 'a') ? '</a>' : '</div>';

    $markLabel = ($variant === 'icon-only') ? 'SlopeGuard' : '';
    $markHtml  = icon($markName, $px, [
      'base'          => $base,
      'class'         => 'sg-brand__mark',
      'label'         => $markLabel,
      'fetchpriority' => 'high',
    ]);

    $taglineHtml = $show_tagline
      ? '<span class="sg-brand__tagline">Advanced Landslide Early Warning System</span>'
      : '';

    return $openTag
      . $markHtml
      . '<span class="sg-brand__text">'
      . '<span class="sg-brand__name">SlopeGuard</span>'
      . $taglineHtml
      . '</span>'
      . $closeTag;
  }
}
