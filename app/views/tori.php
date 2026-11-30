<?php /* $variant: 'logo' | 'hero'. A little tori made of joints, as in the game. */
if (($variant ?? 'logo') === 'logo'): ?>
<svg class="logo-mark" viewBox="0 0 34 34" aria-hidden="true">
  <circle cx="17" cy="11" r="8" fill="#ff7a2f"/>
  <path d="M17 19v8M9 23h16" stroke="#f5ede6" stroke-width="3" stroke-linecap="round"/>
  <circle cx="9" cy="23" r="3" fill="#4da6ff"/><circle cx="25" cy="23" r="3" fill="#ff5466"/>
  <circle cx="14.5" cy="10" r="1.6" fill="#1c0d03"/><circle cx="19.5" cy="10" r="1.6" fill="#1c0d03"/>
</svg>
<?php else: ?>
<svg class="hero-art" viewBox="0 0 320 300" role="img" aria-label="A tori in the dojo">
  <ellipse cx="160" cy="270" rx="120" ry="18" fill="none" stroke="#ff7a2f" stroke-opacity=".35" stroke-width="3"/>
  <ellipse cx="160" cy="270" rx="78" ry="11" fill="#ff7a2f" fill-opacity=".08"/>
  <g stroke="#f5ede6" stroke-width="10" stroke-linecap="round" fill="none">
    <path d="M160 86v86"/>
    <path d="M160 104L118 92L80 62"/><path d="M160 104L204 118L244 96"/>
    <path d="M160 172L134 216L128 262"/><path d="M160 172L190 214L204 258"/>
  </g>
  <rect x="140" y="98" width="40" height="44" rx="12" fill="#f5ede6"/>
  <rect x="144" y="146" width="32" height="30" rx="10" fill="#e8ddd4"/>
  <g>
    <circle cx="160" cy="58" r="30" fill="#ff7a2f"/>
    <path d="M136 50c10-12 38-14 50 0" stroke="#1c0d03" stroke-width="5" stroke-linecap="round" fill="none" opacity=".25"/>
    <circle cx="150" cy="58" r="4.5" fill="#1c0d03"/><circle cx="172" cy="58" r="4.5" fill="#1c0d03"/>
    <path d="M152 71q9 7 18 0" stroke="#1c0d03" stroke-width="3.5" stroke-linecap="round" fill="none"/>
  </g>
  <g>
    <circle cx="160" cy="92" r="7" fill="#4da6ff"/>
    <circle cx="118" cy="92" r="8" fill="#4da6ff"/><circle cx="204" cy="118" r="8" fill="#ff5466"/>
    <circle cx="80" cy="62" r="9" fill="#f5ede6"/><circle cx="244" cy="96" r="9" fill="#f5ede6"/>
    <circle cx="160" cy="172" r="8" fill="#ffc94a"/>
    <circle cx="134" cy="216" r="8" fill="#4da6ff"/><circle cx="190" cy="214" r="8" fill="#ff5466"/>
    <rect x="114" y="258" width="26" height="12" rx="5" fill="#f5ede6"/><rect x="192" y="254" width="26" height="12" rx="5" fill="#f5ede6"/>
  </g>
  <g fill="#ffc94a"><circle cx="270" cy="44" r="3"/><circle cx="54" cy="128" r="2.5"/><circle cx="284" cy="150" r="2"/></g>
</svg>
<?php endif ?>
