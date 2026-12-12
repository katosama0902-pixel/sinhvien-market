// Renders the original illustrations used for listings with no suitable free photo
// (9 generic textbook covers without author/publisher, power bank, fabric wardrobe,
// fairy lights, floral dress, jump rope + ab roller) as 800x800 JPEGs.
// Usage: node make_drawings.cjs <frontend dir with playwright> <out dir> [keys,...]
// Output names are working keys; t0NN/b0N match the listing index / baseline-images.json.
const path = require("path");
const { chromium } = require(path.resolve(process.argv[2], "node_modules", "playwright"));
const OUT = process.argv[3];
const ONLY = process.argv[4] ? process.argv[4].split(",") : null;
const W = 800, H = 800;

const scene = (bg1, bg2, body, floorY = 640) => `
<svg xmlns="http://www.w3.org/2000/svg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}">
  <defs>
    <linearGradient id="wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${bg1}"/><stop offset="1" stop-color="${bg2}"/></linearGradient>
    <radialGradient id="shadow"><stop offset="0" stop-color="#000" stop-opacity=".28"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
    <filter id="soft"><feGaussianBlur stdDeviation="6"/></filter>
  </defs>
  <rect width="${W}" height="${H}" fill="url(#wall)"/>
  <rect y="${floorY}" width="${W}" height="${H - floorY}" fill="#000" opacity=".045"/>
  ${body}
</svg>`;

// ---------- textbooks ----------
function wrap(text, max) {
  const words = text.split(" "); const lines = []; let cur = "";
  for (const w of words) { if ((cur + " " + w).trim().length > max && cur) { lines.push(cur); cur = w; } else cur = (cur + " " + w).trim(); }
  if (cur) lines.push(cur); return lines;
}
const ICONS = {
  marketing: `<g fill="none" stroke="#fff" stroke-width="10" stroke-linejoin="round" stroke-linecap="round">
      <path d="M-120 -10 L-40 -40 L-40 60 L-120 30 Z" fill="#fff" fill-opacity=".25"/><path d="M-40 -40 L60 -90 L60 110 L-40 60"/><path d="M-100 30 L-85 95 L-60 95 L-70 40"/>
      <path d="M90 -30 Q120 10 90 50"/><path d="M110 -60 Q160 10 110 80"/></g>`,
  database: `<g fill="#fff" fill-opacity=".18" stroke="#fff" stroke-width="9">
      ${[0, 1, 2].map(i => `<path d="M-90 ${-90 + i * 62} v50 a90 26 0 0 0 180 0 v-50"/><ellipse cx="0" cy="${-90 + i * 62}" rx="90" ry="26"/>`).join("")}
      <path d="M-90 96 a90 26 0 0 0 180 0" fill="none"/></g>`,
  beam: `<g stroke="#fff" stroke-width="9" fill="none" stroke-linecap="round">
      <path d="M-150 20 Q0 70 150 20" stroke-width="22"/><path d="M-160 50 l20 -30 l20 30 z M140 50 l20 -30 l20 30 z" fill="#fff"/>
      ${[-90, -30, 30, 90].map(x => `<path d="M${x} -110 v70 m-16 -18 l16 18 l16 -18"/>`).join("")}<path d="M-110 -110 H110" stroke-width="6"/></g>`,
  ledger: `<g stroke="#fff" stroke-width="8" fill="none" stroke-linecap="round">
      <path d="M-150 -70 H150 M0 -70 V110"/>
      <text x="-75" y="-90" fill="#fff" stroke="none" font-size="40" font-weight="700" text-anchor="middle" font-family="Segoe UI">NỢ</text>
      <text x="75" y="-90" fill="#fff" stroke="none" font-size="40" font-weight="700" text-anchor="middle" font-family="Segoe UI">CÓ</text>
      ${[-30, 10, 50].map(y => `<path d="M-130 ${y} H-30 M30 ${y} H${y === 10 ? 90 : 130}"/>`).join("")}<path d="M-130 92 H-20 M20 92 H130" stroke-width="5"/><path d="M-130 100 H-20 M20 100 H130" stroke-width="5"/></g>`,
  hotel: `<g fill="#fff">
      <path d="M-120 70 a120 120 0 0 1 240 0 z" fill-opacity=".9"/><rect x="-150" y="70" width="300" height="22" rx="8"/><rect x="-10" y="-70" width="20" height="24" rx="4"/><circle cx="0" cy="-78" r="14"/>
      ${[-70, 0, 70].map(x => `<path transform="translate(${x} -120) scale(.9)" d="M0 -20 L6 -6 L21 -6 L9 3 L13 18 L0 9 L-13 18 L-9 3 L-21 -6 L-6 -6 Z"/>`).join("")}</g>`,
  engine: `<g stroke="#fff" stroke-width="9" fill="none" stroke-linejoin="round">
      <rect x="-60" y="-130" width="120" height="90" rx="8" fill="#fff" fill-opacity=".2"/><path d="M-60 -110 H60 M-60 -95 H60"/>
      <path d="M-22 -40 L-10 40 M22 -40 L10 40"/><circle cx="0" cy="70" r="55"/><circle cx="0" cy="70" r="14" fill="#fff"/><circle cx="0" cy="40" r="12"/>
      <path d="M-80 -130 V-160 M80 -130 V-160 M-95 -160 H-65 M65 -160 H95"/></g>`,
  dna: `<g fill="none" stroke-width="10" stroke-linecap="round">
      <path d="M-60 -150 C60 -110 60 -70 -60 -30 C-180 10 60 50 -60 90 C-180 130 60 170 -60 190" stroke="#fff" transform="translate(30 -20) scale(1 .9)"/>
      <path d="M60 -150 C-60 -110 -60 -70 60 -30 C180 10 -60 50 60 90 C180 130 -60 170 60 190" stroke="#fff" stroke-opacity=".6" transform="translate(-30 -20) scale(1 .9)"/>
      ${[-120, -80, -10, 60, 100, 150].map((y, i) => `<path d="M${i % 2 ? -25 : -45} ${y} H${i % 2 ? 25 : 45}" stroke="#fff" stroke-width="6" transform="translate(0 -20) scale(1 .9)"/>`).join("")}</g>`,
  calculus: `<g stroke="#fff" fill="none" stroke-width="7" stroke-linecap="round">
      <path d="M-150 90 H160 M-130 120 V-150"/><path d="M-120 70 C-60 60 -40 -100 20 -60 S90 40 150 -120" stroke-width="10"/>
      <text x="-40" y="-90" fill="#fff" stroke="none" font-size="110" font-style="italic" font-family="Cambria Math, Times New Roman">∫</text>
      <text x="10" y="-105" fill="#fff" stroke="none" font-size="44" font-style="italic" font-family="Cambria Math, Times New Roman">f(x)dx</text></g>`,
  atom: `<g fill="none" stroke="#fff" stroke-width="8">
      <ellipse rx="150" ry="55"/><ellipse rx="150" ry="55" transform="rotate(60)"/><ellipse rx="150" ry="55" transform="rotate(-60)"/>
      <circle r="22" fill="#fff"/><circle cx="150" cy="0" r="11" fill="#fff"/><circle cx="-75" cy="130" r="11" fill="#fff"/></g>`,
};
function textbook(title, color, dark, icon, bg) {
  const lines = wrap(title.toUpperCase(), 13);
  const fs = lines.length > 2 ? 34 : 40;
  const titleSvg = lines.map((l, i) => `<text x="230" y="${168 + i * (fs + 12)}" text-anchor="middle" font-family="Segoe UI" font-weight="800" font-size="${fs}" fill="#fff" letter-spacing="1">${l}</text>`).join("");
  return scene(bg[0], bg[1], `
  <ellipse cx="410" cy="722" rx="290" ry="34" fill="url(#shadow)"/>
  <g transform="translate(180 95) rotate(-3 230 310)">
    <!-- page block + back cover -->
    <rect x="18" y="14" width="460" height="620" rx="10" fill="${dark}"/>
    <rect x="12" y="8" width="452" height="614" rx="6" fill="#f3efe4"/>
    ${Array.from({ length: 9 }, (_, i) => `<path d="M${456 - i * 1.2} ${14 + i} V${616 - i}" stroke="#d9d2c1" stroke-width="1"/>`).join("")}
    <!-- front cover -->
    <rect x="0" y="0" width="450" height="610" rx="8" fill="${color}"/>
    <rect x="0" y="0" width="34" height="610" rx="6" fill="${dark}" opacity=".55"/>
    <rect x="34" y="0" width="5" height="610" fill="#fff" opacity=".18"/>
    <rect x="60" y="40" width="360" height="54" rx="6" fill="#fff" opacity=".95"/>
    <text x="240" y="78" text-anchor="middle" font-family="Segoe UI" font-weight="800" font-size="30" fill="${dark}" letter-spacing="6">GIÁO TRÌNH</text>
    <g transform="translate(10 0)">${titleSvg}</g>
    <g transform="translate(240 ${lines.length > 2 ? 420 : 410}) scale(.68)">${icon}</g>
    <rect x="34" y="560" width="416" height="50" fill="${dark}" opacity=".5"/>
    <text x="242" y="593" text-anchor="middle" font-family="Segoe UI" font-size="20" fill="#fff" opacity=".9">Dùng cho sinh viên đại học · Tái bản</text>
    <!-- wear: bent corner + sticky note -->
    <path d="M450 18 L432 0 H442 Q450 0 450 8 Z" fill="#fff" opacity=".35"/>
    <rect x="300" y="-26" width="44" height="60" rx="3" fill="#ffd54a" transform="rotate(6 322 4)"/>
  </g>`);
}
const BOOKS = {
  t009: ["Marketing căn bản", "#e0563b", "#8a2717", ICONS.marketing, ["#f6efe7", "#e9dccb"]],
  t049: ["Cơ sở dữ liệu", "#2f6fdb", "#163a7a", ICONS.database, ["#eef2f7", "#dbe2ec"]],
  t068: ["Sức bền vật liệu", "#5b6b7a", "#27323d", ICONS.beam, ["#f1f1ee", "#dfdfd8"]],
  t073: ["Nguyên lý kế toán", "#1f8a70", "#0d4a3b", ICONS.ledger, ["#eef5f1", "#d9e7df"]],
  t087: ["Quản trị lưu trú khách sạn", "#b0457b", "#5e1c3f", ICONS.hotel, ["#f7eef2", "#e9d8e0"]],
  t092: ["Động cơ đốt trong", "#d9822b", "#7a420c", ICONS.engine, ["#f4f0ea", "#e3dacd"]],
  t099: ["Sinh học đại cương", "#3f9b3a", "#1d561a", ICONS.dna, ["#f0f6ec", "#dbe8d3"]],
  b01: ["Toán cao cấp A1", "#6a4bc4", "#33206e", ICONS.calculus, ["#f1eff8", "#dedaf0"]],
  b03: ["Vật lý đại cương", "#1592a8", "#0a4c58", ICONS.atom, ["#edf5f7", "#d6e6ea"]],
};

// ---------- objects ----------
const DRAW = {
  // power bank + coiled cable
  t026: () => scene("#eef0f3", "#d9dde3", `
  <defs><linearGradient id="pb" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#5b6068"/><stop offset=".5" stop-color="#3a3e45"/><stop offset="1" stop-color="#25282d"/></linearGradient>
  <linearGradient id="pbTop" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7a8089"/><stop offset="1" stop-color="#50555d"/></linearGradient></defs>
  <ellipse cx="380" cy="660" rx="260" ry="30" fill="url(#shadow)"/>
  <g transform="rotate(-8 380 420)">
    <path d="M210 190 L250 160 H560 L520 190 Z" fill="url(#pbTop)"/>
    <path d="M520 190 L560 160 V620 L520 650 Z" fill="#2c3036"/>
    <rect x="210" y="190" width="310" height="460" rx="34" fill="url(#pb)"/>
    <rect x="232" y="210" width="40" height="420" rx="20" fill="#fff" opacity=".08"/>
    <rect x="300" y="168" width="56" height="12" rx="3" fill="#15171a" transform="skewX(-45) translate(170 0)"/>
    <rect x="390" y="168" width="34" height="10" rx="5" fill="#15171a" transform="skewX(-45) translate(170 0)"/>
    ${[0, 1, 2, 3].map(i => `<circle cx="${330 + i * 24}" cy="560" r="7" fill="${i < 3 ? "#5fd0ff" : "#3a4048"}"/>`).join("")}
    <circle cx="300" cy="560" r="11" fill="none" stroke="#8a9099" stroke-width="3"/>
    <text x="365" y="430" text-anchor="middle" font-family="Segoe UI" font-weight="600" font-size="30" fill="#c9ced6" opacity=".85">10000mAh</text>
  </g>
  <g fill="none" stroke="#f5f5f5" stroke-width="12" stroke-linecap="round">
    <path d="M555 600 C620 560 700 600 690 640 C680 690 580 690 585 645 C590 600 700 600 705 650 C710 700 600 705 600 660"/>
  </g>
  <g stroke="#cfd3d8" stroke-width="12" fill="none" stroke-linecap="round"><path d="M555 600 C540 610 520 612 500 606" stroke="#f5f5f5"/></g>
  <rect x="690" y="650" width="44" height="26" rx="6" fill="#e4e6ea" stroke="#b9bec5" stroke-width="2" transform="rotate(20 712 663)"/>
  `),

  // fabric wardrobe with half-rolled front flap
  t054: () => scene("#f3eee6", "#e2d8c8", `
  <defs><linearGradient id="fab" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#cbb89c"/><stop offset=".5" stop-color="#dccbb0"/><stop offset="1" stop-color="#c4b091"/></linearGradient>
  <pattern id="weave" width="8" height="8" patternUnits="userSpaceOnUse"><path d="M0 0 H8 M0 4 H8" stroke="#000" stroke-opacity=".035"/></pattern></defs>
  <ellipse cx="400" cy="725" rx="300" ry="28" fill="url(#shadow)"/>
  <rect x="150" y="110" width="500" height="600" rx="16" fill="url(#fab)"/>
  <rect x="150" y="110" width="500" height="600" rx="16" fill="url(#weave)"/>
  <rect x="170" y="150" width="300" height="540" rx="8" fill="#5a4a3a" opacity=".9"/>
  <path d="M180 200 H460" stroke="#9aa3ad" stroke-width="7" stroke-linecap="round"/>
  ${[["#e57373", 205], ["#64b5f6", 255], ["#fff3c4", 305], ["#81c784", 355], ["#9575cd", 405]].map(([c, x]) => `
    <path d="M${x} 200 q0 -14 12 -14" fill="none" stroke="#c9c9c9" stroke-width="4"/>
    <path d="M${x - 36} 228 L${x} 206 L${x + 36} 228 L${x + 30} 420 L${x - 30} 420 Z" fill="${c}" stroke="#000" stroke-opacity=".12"/>`).join("")}
  <rect x="490" y="150" width="140" height="540" rx="8" fill="#6b5a48" opacity=".85"/>
  ${[260, 390, 520].map(y => `<rect x="495" y="${y}" width="130" height="8" fill="#a8927a"/>`).join("")}
  ${[[230, "#90a4ae"], [214, "#f48fb1"], [360, "#ffe082"], [344, "#4db6ac"], [490, "#b0bec5"], [474, "#ef9a9a"], [620, "#a1887f"]].map(([y, c]) => `<rect x="505" y="${y}" width="110" height="18" rx="5" fill="${c}"/>`).join("")}
  <!-- rolled flap -->
  <rect x="160" y="112" width="320" height="58" rx="29" fill="#bfa98a"/>
  <path d="M175 141 H465" stroke="#a88f70" stroke-width="3"/>
  <rect x="210" y="160" width="14" height="40" rx="4" fill="#8d7559"/><rect x="410" y="160" width="14" height="40" rx="4" fill="#8d7559"/>
  <path d="M480 112 V700" stroke="#8d7559" stroke-width="4" stroke-dasharray="6 5"/>
  <rect x="140" y="690" width="520" height="18" rx="5" fill="#9e9e9e"/>
  ${[160, 640].map(x => `<rect x="${x - 6}" y="700" width="12" height="22" rx="3" fill="#757575"/>`).join("")}
  <rect x="150" y="98" width="500" height="18" rx="6" fill="#bdbdbd"/>
  `),

  // fairy lights on a wall
  t074: () => {
    let s = 7; const r = () => ((s = (s * 16807) % 2147483647) / 2147483647);
    const strand = (y0, sag, n, x0 = 40, x1 = 760) => {
      let out = `<path d="M${x0} ${y0} Q400 ${y0 + sag * 2} ${x1} ${y0}" fill="none" stroke="#3b3326" stroke-width="3"/>`;
      for (let i = 1; i < n; i++) {
        const t = i / n, x = x0 + (x1 - x0) * t, y = (1 - t) * (1 - t) * y0 + 2 * (1 - t) * t * (y0 + sag * 2) + t * t * y0;
        const hue = ["#ffd27a", "#ffe9a8", "#ffc46b"][Math.floor(r() * 3)];
        out += `<circle cx="${x}" cy="${y + 10}" r="34" fill="url(#glow)" opacity="${0.55 + r() * 0.3}"/><path d="M${x} ${y} v6" stroke="#3b3326" stroke-width="3"/><ellipse cx="${x}" cy="${y + 12}" rx="6" ry="9" fill="${hue}"/>`;
      }
      return out;
    };
    return scene("#26304a", "#1b2236", `
    <defs><radialGradient id="glow"><stop offset="0" stop-color="#ffe3a0" stop-opacity=".9"/><stop offset=".35" stop-color="#ffb84d" stop-opacity=".35"/><stop offset="1" stop-color="#ffb84d" stop-opacity="0"/></radialGradient></defs>
    <rect x="0" y="640" width="800" height="160" fill="#3a2f26"/>
    ${strand(120, 60, 16)}${strand(250, 70, 16)}${strand(390, 60, 15)}
    <ellipse cx="420" cy="700" rx="170" ry="40" fill="url(#glow)" opacity=".6"/>
    <g fill="none" stroke="#3b3326" stroke-width="3">${[0, 1, 2, 3, 4].map(i => `<ellipse cx="${420 + i * 4}" cy="${700 - i * 3}" rx="${120 - i * 12}" ry="${28 - i * 3}"/>`).join("")}</g>
    ${Array.from({ length: 22 }, (_, i) => { const a = i / 22 * Math.PI * 2; return `<ellipse cx="${420 + Math.cos(a) * 110}" cy="${700 + Math.sin(a) * 25}" rx="5" ry="7" fill="#ffe2a0"/>`; }).join("")}
    <rect x="560" y="690" width="60" height="22" rx="4" fill="#ececec"/><rect x="618" y="694" width="20" height="14" fill="#b0b0b0"/>
    <path d="M540 700 C550 690 555 700 560 700" stroke="#3b3326" stroke-width="3" fill="none"/>
    `, 640);
  },

  // floral maxi dress on a hanger
  t082: () => scene("#f7f1ec", "#ebdfd5", `
  <defs>
    <pattern id="flowers" width="46" height="46" patternUnits="userSpaceOnUse">
      <rect width="46" height="46" fill="#f4ecdd"/>
      ${[[10, 10, "#e98aa2"], [33, 30, "#7fa7d9"], [30, 8, "#f2b35c"], [12, 34, "#e98aa2"]].map(([x, y, c]) => `<g transform="translate(${x} ${y})">${[0, 72, 144, 216, 288].map(a => `<circle cx="${Math.cos(a * Math.PI / 180) * 3.6}" cy="${Math.sin(a * Math.PI / 180) * 3.6}" r="2.8" fill="${c}"/>`).join("")}<circle r="1.8" fill="#fff6c8"/></g>`).join("")}
      <path d="M20 20 q4 -3 8 0 M3 25 q3 -3 6 0" stroke="#7bb37b" stroke-width="1.6" fill="none"/>
    </pattern>
    <linearGradient id="fold" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#000" stop-opacity=".12"/><stop offset=".25" stop-color="#000" stop-opacity="0"/><stop offset=".55" stop-color="#000" stop-opacity=".08"/><stop offset=".8" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".14"/></linearGradient>
  </defs>
  <path d="M400 40 q0 -18 16 -18 q16 0 16 16 q0 12 -14 18 L400 70" fill="none" stroke="#9e9e9e" stroke-width="6" stroke-linecap="round"/>
  <path d="M250 120 Q400 50 550 120" fill="none" stroke="#b07a4a" stroke-width="16" stroke-linecap="round"/>
  <path d="M310 108 L330 190 M490 108 L470 190" stroke="#e9aebd" stroke-width="7"/>
  <path d="M325 180 Q400 210 475 180 L480 300 Q400 318 320 300 Z" fill="url(#flowers)"/>
  <path d="M320 300 Q400 318 480 300 C540 420 610 600 640 770 Q400 800 160 770 C190 600 260 420 320 300 Z" fill="url(#flowers)"/>
  <path d="M320 300 Q400 318 480 300 C540 420 610 600 640 770 Q400 800 160 770 C190 600 260 420 320 300 Z" fill="url(#fold)"/>
  <path d="M330 470 Q340 620 300 775 M400 480 V785 M470 470 Q470 620 510 778" stroke="#000" stroke-opacity=".07" stroke-width="10" fill="none"/>
  <path d="M318 296 Q400 316 482 296" stroke="#c96f86" stroke-width="12" fill="none"/>
  <path d="M440 306 q30 40 10 90 M444 306 q-6 50 -36 80" stroke="#c96f86" stroke-width="7" fill="none" stroke-linecap="round"/>
  `, 800),

  // jump rope + ab roller
  t090: () => scene("#eef3f1", "#d7e2dd", `
  <defs><radialGradient id="tire" cx=".45" cy=".4"><stop offset="0" stop-color="#4a4f57"/><stop offset="1" stop-color="#1d2025"/></radialGradient>
  <linearGradient id="grip" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3d3f44"/><stop offset="1" stop-color="#17181b"/></linearGradient></defs>
  <rect y="520" width="800" height="280" fill="#7aa5a0" opacity=".25"/>
  <ellipse cx="520" cy="560" rx="210" ry="26" fill="url(#shadow)"/>
  <!-- ab roller -->
  <rect x="330" y="398" width="380" height="30" rx="15" fill="url(#grip)"/>
  <rect x="330" y="398" width="110" height="30" rx="15" fill="#e2463a"/><rect x="600" y="398" width="110" height="30" rx="15" fill="#e2463a"/>
  <circle cx="520" cy="413" r="135" fill="url(#tire)"/>
  <circle cx="520" cy="413" r="135" fill="none" stroke="#000" stroke-opacity=".35" stroke-width="14" stroke-dasharray="10 9"/>
  <circle cx="520" cy="413" r="84" fill="#e2463a"/><circle cx="520" cy="413" r="84" fill="none" stroke="#fff" stroke-opacity=".25" stroke-width="6"/>
  ${[0, 60, 120, 180, 240, 300].map(a => `<circle cx="${520 + Math.cos(a * Math.PI / 180) * 52}" cy="${413 + Math.sin(a * Math.PI / 180) * 52}" r="11" fill="#b8352b"/>`).join("")}
  <circle cx="520" cy="413" r="24" fill="#d9d9d9"/><circle cx="520" cy="413" r="9" fill="#9e9e9e"/>
  <!-- jump rope -->
  <path d="M150 660 C40 560 120 470 260 520 C420 580 360 720 210 700 C90 685 120 590 300 640 C470 690 600 730 690 650" fill="none" stroke="#2f80ed" stroke-width="9" stroke-linecap="round"/>
  <g transform="rotate(-25 150 660)"><rect x="70" y="645" width="96" height="30" rx="15" fill="url(#grip)"/><rect x="160" y="650" width="20" height="20" rx="4" fill="#2f80ed"/></g>
  <g transform="rotate(15 690 650)"><rect x="680" y="635" width="96" height="30" rx="15" fill="url(#grip)"/><rect x="664" y="640" width="20" height="20" rx="4" fill="#2f80ed"/></g>
  `, 520),
};
for (const [k, b] of Object.entries(BOOKS)) DRAW[k] = () => textbook(...b);

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: W, height: H } });
  for (const [key, fn] of Object.entries(DRAW)) {
    if (ONLY && !ONLY.includes(key)) continue;
    await page.setContent(`<html><body style="margin:0;background:#fff">${fn()}</body></html>`);
    await page.waitForTimeout(80);
    await page.screenshot({ path: path.join(OUT, `${key}.jpg`), type: "jpeg", quality: 86, clip: { x: 0, y: 0, width: W, height: H } });
    console.log("drew", key);
  }
  await browser.close();
})();
