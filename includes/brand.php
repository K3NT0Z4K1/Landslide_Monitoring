<?php
/**
 * Reusable SlopeGuard live-text wordmark component.
 *
 * Usage:
 *   require_once __DIR__ . '/../includes/brand.php';
 *   render_brand(['variant' => 'horizontal', 'theme' => 'light', 'base' => '../']);
 *
 * Options:
 *   variant: 'horizontal' | 'stacked' | 'icon-only'
 *   theme:   'light' | 'dark' | 'navy' | 'teal'
 *   size:    'sm' | 'md' | 'lg'
 *   base:    relative path prefix to project root (e.g. '../' from dashboard/ or auth/)
 *   tag:     wrapper HTML tag ('div' | 'a')
 *   href:    link URL if tag === 'a'
 *   show_tagline: bool (default true)
 */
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
      'light' => 'assets/img/brand/logo-mark.svg',
      'dark'  => 'assets/img/brand/logo-mark-white.svg',
      'navy'  => 'assets/img/brand/logo-mark-navy.svg',
      'teal'  => 'assets/img/brand/logo-mark-teal.svg',
    ];
    $markSrc = $base . ($markMap[$theme] ?? $markMap['light']);

    $classes = ['sg-brand', 'sg-brand--' . $variant];
    if ($size === 'lg') $classes[] = 'sg-brand--lg';
    if ($class)         $classes[] = $class;

    $classAttr = htmlspecialchars(implode(' ', $classes), ENT_QUOTES, 'UTF-8');
    $srcAttr   = htmlspecialchars($markSrc, ENT_QUOTES, 'UTF-8');
    $altText   = ($variant === 'icon-only') ? 'SlopeGuard' : '';
    $ariaHidden = ($variant === 'icon-only') ? '' : ' aria-hidden="true"';

    $openTag = ($tag === 'a')
      ? '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" class="' . $classAttr . '">'
      : '<div class="' . $classAttr . '">';
    $closeTag = ($tag === 'a') ? '</a>' : '</div>';

    $taglineHtml = $show_tagline
      ? '<span class="sg-brand__tagline">Advanced Landslide Early Warning System</span>'
      : '';

    return $openTag
      . '<img class="sg-brand__mark" src="' . $srcAttr . '" alt="' . $altText . '"' . $ariaHidden . '>'
      . '<span class="sg-brand__text">'
      . '<span class="sg-brand__name">SlopeGuard</span>'
      . $taglineHtml
      . '</span>'
      . $closeTag;
  }
}
