/* ============================================================
   SlopeGuard — Client Icon Helper (Single Source of Truth)
   Reads window.SG_ICON_CFG injected by includes/icons.php.
   ============================================================ */
(function (global) {
  'use strict';

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/"/g, '&quot;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }

  /**
   * Render a 3D icon (<picture>) for size >= min3d (32px), or a flat
   * currentColor inline <svg> for smaller sizes.
   */
  function sgIcon(name, size, opts) {
    var cfg = global.SG_ICON_CFG;
    if (!cfg || !cfg.icons || !cfg.icons[name]) return '';

    var s = Number(size) || 20;
    var o = opts || {};
    var entry = cfg.icons[name];
    var min3d = Number(entry.min3d != null ? entry.min3d : (cfg.min3d || 32));
    var base = cfg.base || '../';
    var v = encodeURIComponent(cfg.v || '1');
    var cls = o.class ? ' ' + String(o.class).trim() : '';
    var idAttr = o.id ? ' id="' + esc(o.id) + '"' : '';
    var imgIdAttr = o.imgId ? ' id="' + esc(o.imgId) + '"' : '';
    var label = o.label ? String(o.label).trim() : '';

    if (s >= min3d && entry['3d']) {
      var prefix = base + 'assets/img/3d/' + entry['3d'];
      var webpSrcset = s <= 64
        ? prefix + '-128.webp?v=' + v + ' 1x, ' + prefix + '-256.webp?v=' + v + ' 2x'
        : prefix + '-256.webp?v=' + v;
      var pngSrc = s <= 64
        ? prefix + '-128.png?v=' + v
        : prefix + '-256.png?v=' + v;
      var pngSrcset = s <= 64
        ? prefix + '-128.png?v=' + v + ' 1x, ' + prefix + '-256.png?v=' + v + ' 2x'
        : prefix + '-256.png?v=' + v;

      var a11y = label ? ' alt="' + esc(label) + '"' : ' alt="" aria-hidden="true"';
      var lazyAttr = o.lazy ? ' loading="lazy"' : '';

      return '<picture class="sg-icon sg-icon--3d' + esc(cls) + '"' + idAttr + '>'
        + '<source type="image/webp" srcset="' + esc(webpSrcset) + '">'
        + '<img' + imgIdAttr + ' src="' + esc(pngSrc) + '" srcset="' + esc(pngSrcset) + '"'
        + ' width="' + s + '" height="' + s + '"' + a11y + lazyAttr + ' decoding="async">'
        + '</picture>';
    }

    if (!entry.flat || !cfg.flat || !cfg.flat[entry.flat]) return '';

    var inner = cfg.flat[entry.flat];
    var svgA11y = label
      ? ' role="img" aria-label="' + esc(label) + '"'
      : ' aria-hidden="true"';

    return '<svg class="sg-icon sg-icon--flat' + esc(cls) + '"' + idAttr
      + ' width="' + s + '" height="' + s + '"'
      + ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
      + ' stroke-linecap="round" stroke-linejoin="round"' + svgA11y + '>'
      + inner
      + '</svg>';
  }

  /**
   * Build 1x/2x URLs for Leaflet pin icons from the single icon map.
   */
  function sgPinUrls(name) {
    var cfg = global.SG_ICON_CFG;
    if (!cfg || !cfg.icons || !cfg.icons[name] || !cfg.icons[name]['3d']) {
      return null;
    }
    var base = cfg.base || '../';
    var v = encodeURIComponent(cfg.v || '1');
    var prefix = base + 'assets/img/3d/' + cfg.icons[name]['3d'];
    return {
      webp1x: prefix + '-128.webp?v=' + v,
      webp2x: prefix + '-256.webp?v=' + v,
      png1x:  prefix + '-128.png?v=' + v,
      png2x:  prefix + '-256.png?v=' + v
    };
  }

  global.sgIcon = sgIcon;
  global.sgPinUrls = sgPinUrls;
})(window);
