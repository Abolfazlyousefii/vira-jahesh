(function (root) {
  'use strict';

  // Original vector product illustrations for the offline catalog prototype.
  // Every render has isolated paint/filter IDs, so inline and data-URL use are both safe.
  let serial = 0;
  const names = { case:'گارد گوشی', cable:'کابل اتصال', lamp:'چراغ مطالعه', tshirt:'تیشرت', bulb:'لامپ', jeans:'شلوار جین', glass:'محافظ صفحه' };

  function color(value) {
    const text = String(value || '');
    if (/^#[0-9a-f]{6}$/i.test(text)) return text;
    if (/^#[0-9a-f]{3}$/i.test(text)) return '#' + text.slice(1).split('').map((part) => part + part).join('');
    return '#168b85';
  }

  function blend(first, second, ratio) {
    const a = [1, 3, 5].map((at) => parseInt(first.slice(at, at + 2), 16));
    const b = [1, 3, 5].map((at) => parseInt(second.slice(at, at + 2), 16));
    return '#' + a.map((value, index) => Math.round(value + (b[index] - value) * ratio).toString(16).padStart(2, '0')).join('');
  }

  function defs(id, accent) {
    const light = blend(accent, '#ffffff', 0.39);
    const pale = blend(accent, '#ffffff', 0.77);
    const shade = blend(accent, '#1b2938', 0.26);
    return '<defs>' +
      '<linearGradient id="' + id + '-bg" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#fcfdfd"/><stop offset="1" stop-color="' + blend(accent, '#ffffff', 0.94) + '"/></linearGradient>' +
      '<radialGradient id="' + id + '-halo" cx="45%" cy="40%" r="58%"><stop stop-color="' + pale + '" stop-opacity=".42"/><stop offset="1" stop-color="' + pale + '" stop-opacity="0"/></radialGradient>' +
      '<linearGradient id="' + id + '-paint" x1="0" y1="0" x2="1" y2=".8"><stop stop-color="' + light + '"/><stop offset=".42" stop-color="' + accent + '"/><stop offset="1" stop-color="' + shade + '"/></linearGradient>' +
      '<linearGradient id="' + id + '-soft" x1="0" y1="0" x2="1" y2="1"><stop stop-color="' + pale + '"/><stop offset=".5" stop-color="' + light + '"/><stop offset="1" stop-color="' + accent + '"/></linearGradient>' +
      '<linearGradient id="' + id + '-darkpaint" x1="0" y1="0" x2="1" y2="1"><stop stop-color="' + accent + '"/><stop offset="1" stop-color="' + blend(accent, '#152936', 0.53) + '"/></linearGradient>' +
      '<linearGradient id="' + id + '-white" x1="0" y1="0" x2="1" y2=".9"><stop stop-color="#ffffff"/><stop offset=".55" stop-color="#f1f4f4"/><stop offset="1" stop-color="#dce4e6"/></linearGradient>' +
      '<linearGradient id="' + id + '-metal" x1="0" y1="0" x2="1" y2="0"><stop stop-color="#8796a2"/><stop offset=".27" stop-color="#eef2f4"/><stop offset=".56" stop-color="#d2dbe0"/><stop offset="1" stop-color="#8d9ba7"/></linearGradient>' +
      '<linearGradient id="' + id + '-ink" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#4d6170"/><stop offset=".45" stop-color="#293f4f"/><stop offset="1" stop-color="#1a2936"/></linearGradient>' +
      '<linearGradient id="' + id + '-wood" x1="0" y1="0" x2="1" y2="0"><stop stop-color="#deb78f"/><stop offset=".5" stop-color="#b78257"/><stop offset="1" stop-color="#96613f"/></linearGradient>' +
      '<filter id="' + id + '-drop" x="-45%" y="-35%" width="190%" height="190%"><feDropShadow dx="1" dy="5" stdDeviation="3.4" flood-color="#23394a" flood-opacity=".15"/></filter>' +
      '<filter id="' + id + '-ground" x="-30%" y="-150%" width="160%" height="400%"><feGaussianBlur stdDeviation="3.3"/></filter>' +
      '</defs>';
  }

  const drawings = {
    case(p) {
      return '<g transform="rotate(-10 80 80)" filter="' + p.drop + '">' +
        '<rect x="48" y="17" width="67" height="126" rx="17" fill="' + p.darkpaint + '"/>' +
        '<rect x="43" y="14" width="67" height="126" rx="17" fill="' + p.paint + '"/>' +
        '<rect x="47" y="18" width="59" height="118" rx="13" fill="none" stroke="#fff" stroke-opacity=".29" stroke-width="1.2"/>' +
        '<path d="M53 131V36q0-12 11-13" fill="none" stroke="#fff" stroke-opacity=".2" stroke-width="2" stroke-linecap="round"/>' +
        '<rect x="50" y="23" width="34" height="36" rx="10" fill="' + p.darkpaint + '" stroke="#fff" stroke-opacity=".18"/>' +
        '<circle cx="60" cy="34" r="7.4" fill="#93a9b5"/><circle cx="60" cy="34" r="5.6" fill="#172936"/><circle cx="58.5" cy="32.5" r="1.9" fill="#7798aa"/><circle cx="61.5" cy="36" r="1.1" fill="#354d61"/>' +
        '<circle cx="73" cy="47" r="7.4" fill="#93a9b5"/><circle cx="73" cy="47" r="5.6" fill="#172936"/><circle cx="71.5" cy="45.5" r="1.9" fill="#7798aa"/><circle cx="74.5" cy="49" r="1.1" fill="#354d61"/>' +
        '<circle cx="73" cy="32" r="3" fill="#fff4d8"/><circle cx="59" cy="49" r="2" fill="#203c47" opacity=".8"/>' +
        '<path d="M112 48v20M42 54v12M42 73v12" stroke="' + p.edge + '" stroke-width="2.6" stroke-linecap="round"/>' +
        '<path d="M63 139h24" stroke="#162c35" stroke-opacity=".2" stroke-width="2" stroke-linecap="round"/>' +
        '</g>';
    },
    cable(p) {
      const path = 'M46 51C25 65 21 112 52 128C92 149 137 114 121 79C106 46 62 61 67 88C72 111 103 104 108 88C112 74 103 57 108 46';
      return '<g filter="' + p.drop + '">' +
        '<path d="' + path + '" fill="none" stroke="#23394a" stroke-opacity=".15" stroke-width="11" transform="translate(1 3)"/>' +
        '<path d="' + path + '" fill="none" stroke="' + p.darkpaint + '" stroke-width="8.5" stroke-linecap="round"/>' +
        '<path d="' + path + '" fill="none" stroke="' + p.light + '" stroke-opacity=".5" stroke-width="2" stroke-linecap="round" transform="translate(-1 -1)"/>' +
        '<g transform="rotate(-13 44 38)"><rect x="36" y="12" width="17" height="23" rx="2.8" fill="' + p.metal + '"/><rect x="39" y="15" width="11" height="8" rx="1" fill="#78909c"/><rect x="41" y="17" width="2" height="4" rx=".4" fill="#243f4e"/><rect x="46" y="17" width="2" height="4" rx=".4" fill="#243f4e"/><rect x="32" y="29" width="25" height="27" rx="7" fill="' + p.paint + '"/><path d="M36 34v12" stroke="#fff" stroke-opacity=".3" stroke-width="2" stroke-linecap="round"/><path d="M38 52v6M44 52v7M50 52v6" stroke="' + p.edge + '" stroke-width="1.8"/></g>' +
        '<g transform="rotate(12 109 33)"><rect x="101" y="15" width="15" height="16" rx="5" fill="' + p.metal + '"/><rect x="104" y="17" width="9" height="4" rx="2" fill="#405765"/><rect x="98" y="27" width="21" height="25" rx="7" fill="' + p.paint + '"/><path d="M102 32v9" stroke="#fff" stroke-opacity=".3" stroke-width="1.8" stroke-linecap="round"/><path d="M104 49v6M110 49v6M115 48v5" stroke="' + p.edge + '" stroke-width="1.8"/></g>' +
        '</g>';
    },
    lamp(p) {
      return '<path d="M48 68L28 130q50 15 98-3L96 64z" fill="#f3e5b3" opacity=".17"/>' +
        '<g filter="' + p.drop + '">' +
        '<ellipse cx="84" cy="134" rx="39" ry="9" fill="#a9b9be"/><path d="M45 132q2-9 38-9t40 9v3q-39 14-78 0z" fill="' + p.white + '"/>' +
        '<ellipse cx="83" cy="130" rx="37" ry="7" fill="#f4f7f6"/>' +
        '<path d="M83 125l14-40-26-29" fill="none" stroke="' + p.ink + '" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>' +
        '<path d="M86 123l14-39-26-29" fill="none" stroke="#a6b8bf" stroke-width="2" stroke-linecap="round"/>' +
        '<circle cx="97" cy="85" r="6" fill="' + p.metal + '"/><circle cx="97" cy="85" r="2.3" fill="#4c6471"/>' +
        '<g transform="rotate(-24 72 56)"><rect x="60" y="25" width="25" height="16" rx="8" fill="' + p.darkpaint + '"/><path d="M59 37q12-7 27 0l17 31q-29 17-62 0z" fill="' + p.paint + '"/><ellipse cx="72" cy="68" rx="31" ry="9" fill="#e6e9df"/><ellipse cx="72" cy="68" rx="25" ry="6" fill="#fffbe5"/><path d="M60 42L50 62" stroke="#fff" stroke-opacity=".32" stroke-width="3" stroke-linecap="round"/></g>' +
        '<ellipse cx="83" cy="130" rx="8" ry="2.6" fill="#dde7e8"/>' +
        '</g>';
    },
    tshirt(p) {
      return '<g transform="rotate(-5 80 80)" filter="' + p.drop + '">' +
        '<path d="M54 31l15-6q11 9 22 0l15 6 25 27-21 17-7-10 5 66q-28 12-56 0l5-66-7 10-21-17z" fill="' + p.paint + '"/>' +
        '<path d="M54 31l10 14-7 20-7 10-21-17z" fill="' + p.soft + '" opacity=".58"/><path d="M106 31l-9 16 6 18 7 10 21-17z" fill="' + p.darkpaint + '" opacity=".5"/>' +
        '<path d="M69 25q11 8 22 0l2 9q-13 12-26 0z" fill="' + p.edge + '"/><path d="M71 27q9 7 18 0v5q-9 7-18 0z" fill="#f0f3f2"/>' +
        '<path d="M57 41l-6 19M104 41l7 19" stroke="#fff" stroke-opacity=".25" stroke-width="1.5" stroke-linecap="round"/>' +
        '<path d="M63 51c-5 22-4 44-3 69M98 54c4 23 3 47 4 65" fill="none" stroke="#fff" stroke-opacity=".16" stroke-width="3" stroke-linecap="round"/>' +
        '<path d="M53 125q27 10 54 0" stroke="' + p.edge + '" stroke-opacity=".4" stroke-width="1.2" fill="none"/><path d="M33 60l16 11M113 70l15-12" stroke="' + p.edge + '" stroke-opacity=".35" stroke-width="1.2"/>' +
        '</g>';
    },
    bulb(p) {
      return '<g transform="rotate(18 80 80)"><path fill="'+p.metal+'" d="M66 109h28v26l-9 7H75l-9-7z"/><path d="M66 116h28m-28 7h28m-28 7h28" stroke="#718494" stroke-width="3"/><path fill="'+p.paint+'" d="M42 67h76l-20 47H62z"/><path fill="'+p.white+'" stroke="#b5bdc2" d="M42 67a38 38 0 1 1 76 0v5H42z"/><path stroke="white" opacity=".8" d="M55 77l15 30" stroke-width="7" stroke-linecap="round"/></g>';
    },
    jeans(p) {
      return '<g transform="rotate(-9 80 80)"><path fill="'+p.darkpaint+'" d="M45 24h70l7 111-32 2-10-70-10 70-32-2z"/><path d="M45 33h70M80 33v27m-35-9q16 0 17-17m53 17q-16 0-17-17M40 128l29 2m22 0 29-2" stroke="#ecd7bb" stroke-width="2" fill="none"/><circle cx="80" cy="29" r="3" fill="#e1b580"/></g>';
    },
    glass(p) {
      return '<g transform="rotate(17 80 80)"><rect x="54" y="20" width="69" height="122" rx="12" fill="'+p.darkpaint+'"/><rect x="36" y="23" width="65" height="119" rx="11" fill="'+p.soft+'" fill-opacity=".72" stroke="#485e70" stroke-width="4"/><path d="M55 54l16-16m-17 42 39-39" stroke="white" stroke-width="5" stroke-linecap="round"/><rect x="58" y="28" width="20" height="5" rx="3" fill="#344b5c"/></g>';
    }
  };

  function svg(type, accent = '#168b85') {
    const selected = Object.prototype.hasOwnProperty.call(drawings, type) ? type : 'case';
    const paint = color(accent);
    const id = 'catalog-art-' + (++serial);
    const p = { accent: paint, light: blend(paint, '#ffffff', 0.48), edge: blend(paint, '#102f3c', 0.48) };
    ['bg', 'halo', 'paint', 'soft', 'darkpaint', 'white', 'metal', 'ink', 'wood', 'drop', 'ground'].forEach((name) => { p[name] = 'url(#' + id + '-' + name + ')'; });
    return '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160" viewBox="0 0 160 160" role="img" aria-label="' + names[selected] + '" focusable="false">' + defs(id, paint) +
      '<rect width="160" height="160" rx="20" fill="' + p.bg + '"/>' +
      '<ellipse cx="77" cy="70" rx="73" ry="69" fill="' + p.halo + '"/>' +
      '<ellipse cx="83" cy="140" rx="43" ry="5" fill="#243e4d" opacity=".12" filter="' + p.ground + '"/>' +
      drawings[selected](p) + '</svg>';
  }

  function url(type, accent) {
    return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg(type, accent));
  }

  root.ViraPreviewArt = Object.freeze({ svg, url });
})(typeof window !== 'undefined' ? window : globalThis);
