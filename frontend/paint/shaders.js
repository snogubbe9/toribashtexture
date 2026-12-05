// GLSL for the paint engine. Everything here works on sRGB-encoded, premultiplied RGBA8 layers.
export const MAX_STAMPS = 16;

const HEAD = 'precision highp float;\nprecision highp int;\nprecision highp sampler2D;\n';

export const FULL_VERT = `${HEAD}
in vec3 position; out vec2 vUv;
void main(){ vUv = position.xy * .5 + .5; gl_Position = vec4(position.xy, 0., 1.); }`;

// Mesh rasterised in UV space: each fragment is one texel and knows where it sits in the world.
export const UV_VERT = `${HEAD}
in vec3 position; in vec3 normal; in vec2 uv;
uniform mat4 uModel; uniform mat3 uNormal;
out vec3 vW; out vec3 vN;
void main(){ vW = (uModel * vec4(position, 1.)).xyz; vN = uNormal * normal; gl_Position = vec4(uv * 2. - 1., 0., 1.); }`;

export const WORLD_VERT = `${HEAD}
in vec3 position; in vec2 uv;
uniform mat4 modelMatrix, viewMatrix, projectionMatrix;
out vec2 vUv; out float vZ;
void main(){ vUv = uv; gl_Position = projectionMatrix * viewMatrix * modelMatrix * vec4(position, 1.); vZ = gl_Position.w; }`;

// rgb = linear depth / far, a = part id
export const ID_FRAG = `${HEAD}
in float vZ; uniform float uId, uFar; out vec4 o;
void main(){ vec3 e = fract(clamp(vZ / uFar, 0., .99999) * vec3(1., 255., 65025.)); e -= e.yzz * vec3(1./255., 1./255., 0.); o = vec4(e, uId / 255.); }`;

export const ALBEDO_FRAG = `${HEAD}
in vec2 vUv; uniform sampler2D uMap; uniform bool uHas; uniform vec3 uColor; out vec4 o;
void main(){ o = vec4(uHas ? texture(uMap, vUv).rgb : uColor, 1.); }`;

export const WHITE_FRAG = `${HEAD} uniform vec4 uColor; out vec4 o; void main(){ o = uColor; }`;

// Output: uMono -> rgb = best edge coverage (MAX blended), a = built-up flow (over blended); the stroke's alpha is min(a, coverage),
// so overlapping stamps can't turn a smooth edge into a staircase. Otherwise -> premultiplied colour.
// Every edge is at least about one texel soft, measured with the texel's footprint on screen.
export const STAMP_FRAG = `${HEAD}
in vec3 vW; in vec3 vN; out vec4 o;
uniform mat4 uVP; uniform vec3 uCam; uniform vec2 uView; uniform float uFar, uBias, uPx;
uniform bool uProject, uOcclude, uMono; uniform sampler2D uDepth;
uniform int uCount; uniform vec4 uS[${MAX_STAMPS}]; uniform vec4 uD[${MAX_STAMPS}];
uniform vec3 uColor; uniform float uHard, uRound; uniform bool uUseTip; uniform sampler2D uTip;
uniform int uSource; uniform sampler2D uAlbedo; uniform vec2 uCloneOff;
uniform int uStencilMode; uniform sampler2D uStencil; uniform vec4 uStencilPos; uniform float uStencilAspect;
vec2 turn(vec2 p, float ca, float sa){ return vec2(ca * p.x + sa * p.y, -sa * p.x + ca * p.y); }
float lit(ivec2 p, float w, float bias){
  vec4 t = texelFetch(uDepth, clamp(p, ivec2(0), textureSize(uDepth, 0) - 1), 0);
  float d = t.a == 0. ? 1. : dot(t.rgb, vec3(1., 1./255., 1./65025.));
  return w > d * uFar + bias ? 0. : 1.;
}
void main(){
  vec4 clip = uVP * vec4(vW, 1.);
  vec2 scr = (clip.xy / max(clip.w, 1e-4) * .5 + .5) * uView, dx = dFdx(scr), dy = dFdy(scr);
  if (clip.w <= 0.) discard;
  float weight = 1.;
  if (uProject) {
    if (scr.x < 0. || scr.y < 0. || scr.x >= uView.x || scr.y >= uView.y) discard;
    float f = dot(normalize(vN), normalize(uCam - vW));
    if (uOcclude) {
      weight = smoothstep(.02, .14, f);
      if (weight <= 0.) discard;
      float bias = uBias + uPx * clip.w * 2. * sqrt(max(0., 1. - f * f)) / max(f, .05);
      vec2 g = scr - .5, k = fract(g); ivec2 b = ivec2(floor(g));
      weight *= mix(mix(lit(b, clip.w, bias), lit(b + ivec2(1, 0), clip.w, bias), k.x), mix(lit(b + ivec2(0, 1), clip.w, bias), lit(b + ivec2(1, 1), clip.w, bias), k.x), k.y);
      if (weight <= 0.) discard;
    }
  }
  float sm = 1.; vec3 sc = uColor;
  if (uStencilMode > 0) {
    float ca = cos(uStencilPos.w), sa = sin(uStencilPos.w); vec2 k = uStencilPos.z * vec2(1., uStencilAspect);
    vec2 q = turn(scr - uStencilPos.xy, ca, sa) / k;
    if (abs(q.x) > 1. || abs(q.y) > 1.) discard;
    vec4 st = textureGrad(uStencil, q * .5 + .5, turn(dx, ca, sa) / k * .5, turn(dy, ca, sa) / k * .5);
    if (uStencilMode == 1) { sm = st.a; sc = st.rgb; } else sm = st.a * dot(st.rgb, vec3(.299, .587, .114));
  }
  float texel = max(length(dx), length(dy)), cover = 0.; vec4 acc = vec4(0.);
  for (int i = 0; i < uCount; i++) {
    float r = max(uS[i].z, texel * .7), thin = uS[i].z / r, ca = cos(uS[i].w), sa = sin(uS[i].w);   // never thinner than a texel: fade instead of breaking up
    vec2 sq = vec2(1., 1. / uRound) / r, q = turn(scr - uS[i].xy, ca, sa) * sq;
    if (abs(q.x) >= 1. || abs(q.y) >= 1.) continue;
    vec2 gx = turn(dx, ca, sa) * sq, gy = turn(dy, ca, sa) * sq;
    float a, edge = 1.;
    if (uUseTip) a = textureGrad(uTip, q * .5 + .5, gx * .5, gy * .5).r;
    else {
      float L = length(q), aa = clamp(max(L > 1e-4 ? (abs(dot(q, gx)) + abs(dot(q, gy))) / L * 1.4 : 0., 1. / r), 0., .95);
      edge = 1. - smoothstep(1. - aa, 1., L);
      a = 1. - smoothstep(min(uHard, 1. - aa), 1., L);
    }
    edge *= weight * sm * thin; a *= uD[i].z * weight * sm * thin;
    if (a <= 0.) continue;
    vec3 c = sc;
    if (uSource > 0) {
      vec2 p = uSource == 1 ? scr + uCloneOff : scr - uD[i].xy;
      vec4 al = textureLod(uAlbedo, p / uView, 0.);
      if (al.a < .99 || p.x < 0. || p.y < 0. || p.x > uView.x || p.y > uView.y) continue;
      c = al.rgb;
    }
    cover = max(cover, edge);
    acc = vec4(c * a, a) + acc * (1. - a);
  }
  if (acc.a <= 0.) discard;
  o = uMono ? vec4(vec3(cover), acc.a) : acc;
}`;

// 3x3 growth of "nearest covered texel" offsets, run a few times (rg = offset + 128, a = valid)
export const GROW_FRAG = `${HEAD}
uniform sampler2D uSrc; uniform bool uFirst; out vec4 o;
void main(){
  ivec2 p = ivec2(gl_FragCoord.xy), m = textureSize(uSrc, 0) - 1; vec4 t = texelFetch(uSrc, p, 0);
  if (uFirst) { o = t.a > 0. ? vec4(128./255., 128./255., 0., 1.) : vec4(128./255., 128./255., 0., 0.); return; }
  if (t.a > 0.) { o = t; return; }
  float best = 1e9; vec2 off = vec2(0.); bool ok = false;
  for (int y = -1; y <= 1; y++) for (int x = -1; x <= 1; x++) {
    ivec2 q = p + ivec2(x, y); if (any(lessThan(q, ivec2(0))) || any(greaterThan(q, m))) continue;
    vec4 n = texelFetch(uSrc, q, 0); if (n.a <= 0.) continue;
    vec2 d = vec2(x, y) + round(n.rg * 255.) - 128.; float l = dot(d, d); if (l < best) { best = l; off = d; ok = true; }
  }
  o = vec4((off + 128.) / 255., 0., ok ? 1. : 0.);
}`;

// Layer + live stroke -> new layer. uOffsets pulls the stroke a few texels past UV island edges so seams never show.
export const APPLY_FRAG = `${HEAD}
uniform sampler2D uLayer, uStroke, uOffsets, uSel; uniform bool uDilate, uKeepAlpha, uUseSel, uMono; uniform vec3 uColor; uniform int uMode; uniform float uOpacity, uBlur; out vec4 o;
vec4 L(ivec2 p, ivec2 m){ return texelFetch(uLayer, clamp(p, ivec2(0), m), 0); }
void main(){
  ivec2 p = ivec2(gl_FragCoord.xy), q = p, m = textureSize(uLayer, 0) - 1;
  if (uDilate) q = clamp(p + ivec2(round(texelFetch(uOffsets, p, 0).rg * 255.)) - 128, ivec2(0), m);
  vec4 s = texelFetch(uStroke, q, 0); if (uMono) { float a = min(s.a, s.r); s = vec4(uColor * a, a); } s *= uOpacity; if (uUseSel) s *= texelFetch(uSel, p, 0).a; vec4 d = texelFetch(uLayer, p, 0);
  if (uMode == 0) o = uKeepAlpha ? vec4(s.rgb * d.a + d.rgb * (1. - s.a), d.a) : s + d * (1. - s.a);
  else if (uMode == 1) o = uKeepAlpha ? d : d * (1. - s.a);
  else if (uMode == 2) {
    vec4 sum = vec4(0.); float w = 0.;
    for (int y = -3; y <= 3; y++) for (int x = -3; x <= 3; x++) {
      float g = exp(-float(x * x + y * y) / 6.); sum += g * L(p + ivec2(round(vec2(x, y) * uBlur)), m); w += g;
    }
    o = mix(d, sum / w, s.a); if (uKeepAlpha) o = vec4(d.a > 0. && o.a > 0. ? o.rgb / o.a * d.a : d.rgb, d.a);
  } else {
    vec3 c = d.a > 0. ? d.rgb / d.a : vec3(0.);
    c = uMode == 3 ? c + (1. - c) * s.a * .5 * (.25 + c) : uMode == 4 ? c * (1. - s.a * .5) : mix(c, vec3(dot(c, vec3(.299, .587, .114))), uMode == 5 ? s.a : -s.a * .7);
    o = vec4(clamp(c, 0., 1.) * d.a, d.a);
  }
}`;

// W3C compositing with blend modes. Order is part of the project file format: only append.
export const BLEND_MODES = ['Normal', 'Multiply', 'Screen', 'Overlay', 'Add (Linear dodge)', 'Darken', 'Lighten', 'Soft light', 'Difference', 'Color',
  'Color dodge', 'Color burn', 'Linear burn', 'Hard light', 'Vivid light', 'Linear light', 'Pin light', 'Hard mix', 'Exclusion', 'Subtract', 'Divide', 'Hue', 'Saturation', 'Luminosity', 'Darker color', 'Lighter color'];
/** How the menu groups them */
export const BLEND_GROUPS = [['Basic', [0]], ['Darken', [5, 1, 11, 12, 24]], ['Lighten', [6, 2, 10, 4, 25]], ['Contrast', [3, 7, 13, 14, 15, 16, 17]], ['Compare', [8, 18, 19, 20]], ['Color', [21, 22, 9, 23]]];
export const BLEND_FRAG = `${HEAD}
uniform sampler2D uDst, uSrc, uMask, uClip, uClipMask; uniform bool uUseMask, uUseClip, uUseClipMask; uniform float uOpacity; uniform int uMode; out vec4 o;
float lum(vec3 c){ return dot(c, vec3(.3, .59, .11)); }
float sat(vec3 c){ return max(c.r, max(c.g, c.b)) - min(c.r, min(c.g, c.b)); }
vec3 setLum(vec3 c, float l){ c += l - lum(c); float n = min(c.r, min(c.g, c.b)), x = max(c.r, max(c.g, c.b)), k = lum(c);
  if (n < 0.) c = k + (c - k) * k / max(k - n, 1e-5); if (x > 1.) c = k + (c - k) * (1. - k) / max(x - k, 1e-5); return c; }
vec3 setSat(vec3 c, float s){ float n = min(c.r, min(c.g, c.b)), x = max(c.r, max(c.g, c.b)); return x > n ? (c - n) * s / (x - n) : vec3(0.); }
vec3 dodge(vec3 b, vec3 s){ return mix(min(vec3(1.), b / max(1. - s, 1e-4)), vec3(0.), vec3(equal(b, vec3(0.)))); }
vec3 burn(vec3 b, vec3 s){ return mix(1. - min(vec3(1.), (1. - b) / max(s, 1e-4)), vec3(1.), vec3(equal(b, vec3(1.)))); }
vec3 hard(vec3 b, vec3 s){ return mix(2. * b * s, 1. - 2. * (1. - b) * (1. - s), step(.5, s)); }
vec3 vivid(vec3 b, vec3 s){ return mix(burn(b, 2. * s), dodge(b, 2. * (s - .5)), step(.5, s)); }
vec3 B(vec3 b, vec3 s){
  if (uMode == 1) return b * s;
  if (uMode == 2) return b + s - b * s;
  if (uMode == 3) return hard(s, b);
  if (uMode == 4) return min(vec3(1.), b + s);
  if (uMode == 5) return min(b, s);
  if (uMode == 6) return max(b, s);
  if (uMode == 7) return (1. - 2. * s) * b * b + 2. * s * b;
  if (uMode == 8) return abs(b - s);
  if (uMode == 9) return setLum(s, lum(b));
  if (uMode == 10) return dodge(b, s);
  if (uMode == 11) return burn(b, s);
  if (uMode == 12) return max(vec3(0.), b + s - 1.);
  if (uMode == 13) return hard(b, s);
  if (uMode == 14) return vivid(b, s);
  if (uMode == 15) return clamp(b + 2. * s - 1., 0., 1.);
  if (uMode == 16) return mix(min(b, 2. * s), max(b, 2. * s - 1.), step(.5, s));
  if (uMode == 17) return step(1., b + s);
  if (uMode == 18) return b + s - 2. * b * s;
  if (uMode == 19) return max(vec3(0.), b - s);
  if (uMode == 20) return min(vec3(1.), b / max(s, 1e-4));
  if (uMode == 21) return setLum(setSat(s, sat(b)), lum(b));
  if (uMode == 22) return setLum(setSat(b, sat(s)), lum(b));
  if (uMode == 23) return setLum(b, lum(s));
  if (uMode == 24) return lum(b) <= lum(s) ? b : s;
  if (uMode == 25) return lum(b) >= lum(s) ? b : s;
  return s;
}
void main(){
  ivec2 p = ivec2(gl_FragCoord.xy); vec4 d = texelFetch(uDst, p, 0), s = texelFetch(uSrc, p, 0) * uOpacity;
  if (uUseMask) s *= lum(texelFetch(uMask, p, 0).rgb);
  if (uUseClip) { s *= texelFetch(uClip, p, 0).a; if (uUseClipMask) s *= lum(texelFetch(uClipMask, p, 0).rgb); }
  if (s.a <= 0.) { o = d; return; }
  if (uMode == 0) { o = s + d * (1. - s.a); return; }
  vec3 cs = s.rgb / s.a, cb = d.a > 0. ? d.rgb / d.a : vec3(0.);
  o = vec4(s.rgb * (1. - d.a) + d.rgb * (1. - s.a) + s.a * d.a * clamp(B(clamp(cb, 0., 1.), clamp(cs, 0., 1.)), 0., 1.), s.a + d.a * (1. - s.a));
}`;

// Selection maths. uOp: 0 replace, 1 add, 2 subtract, 3 intersect, 4 invert, 5 feather, 6 grow, 7 shrink
export const SEL_FRAG = `${HEAD}
uniform sampler2D uA, uB, uOffsets; uniform bool uHasA, uHasB, uDilate; uniform int uOp; uniform float uRadius; out vec4 o;
float A(ivec2 p){ return uHasA ? texelFetch(uA, clamp(p, ivec2(0), textureSize(uA, 0) - 1), 0).a : 0.; }
void main(){
  ivec2 p = ivec2(gl_FragCoord.xy), q = p; float a = A(p), b = 0., v = 0.;
  if (uHasB) { if (uDilate) q = clamp(p + ivec2(round(texelFetch(uOffsets, p, 0).rg * 255.)) - 128, ivec2(0), textureSize(uB, 0) - 1); b = clamp(texelFetch(uB, q, 0).a, 0., 1.); }
  if (uOp == 0) v = b; else if (uOp == 1) v = max(a, b); else if (uOp == 2) v = a * (1. - b); else if (uOp == 3) v = min(a, b); else if (uOp == 4) v = 1. - a;
  else if (uOp == 5) { float w = 0.; for (int y = -5; y <= 5; y++) for (int x = -5; x <= 5; x++) { float g = exp(-float(x * x + y * y) / 12.); v += g * A(p + ivec2(round(vec2(x, y) * uRadius))); w += g; } v /= w; }
  else { v = a; int r = int(ceil(uRadius)); for (int y = -r; y <= r; y++) for (int x = -r; x <= r; x++) if (float(x * x + y * y) <= uRadius * uRadius + .5) { float t = A(p + ivec2(x, y)); v = uOp == 6 ? max(v, t) : min(v, t); } }
  o = vec4(v);
}`;

export const MASK_FRAG = `${HEAD}
uniform sampler2D uSrc, uMask; uniform bool uHas, uInvert, uLum; out vec4 o;
void main(){ ivec2 p = ivec2(gl_FragCoord.xy); float m = 1.; if (uHas) { vec4 t = texelFetch(uMask, p, 0); m = uLum ? dot(t.rgb, vec3(.3, .59, .11)) : t.a; } o = texelFetch(uSrc, p, 0) * (uInvert ? 1. - m : m); }`;

// next where selected, old elsewhere
export const MIX_FRAG = `${HEAD}
uniform sampler2D uOld, uNew, uSel; out vec4 o;
void main(){ ivec2 p = ivec2(gl_FragCoord.xy); o = mix(texelFetch(uOld, p, 0), texelFetch(uNew, p, 0), texelFetch(uSel, p, 0).a); }`;

export const XF_FRAG = `${HEAD}
in vec2 vUv; uniform sampler2D uBase, uFloat; uniform mat3 uInv; out vec4 o;
void main(){ vec2 q = (uInv * vec3(vUv, 1.)).xy; vec4 f = any(lessThan(q, vec2(0.))) || any(greaterThan(q, vec2(1.))) ? vec4(0.) : texture(uFloat, q); o = f + texelFetch(uBase, ivec2(gl_FragCoord.xy), 0) * (1. - f.a); }`;

// 1 hue/sat/light 2 brightness/contrast 3 levels 4 invert 5 posterize 6 blur 7 sharpen 8 noise 9 colour balance 10 threshold
export const ADJ_FRAG = `${HEAD}
uniform sampler2D uSrc, uSel; uniform bool uUseSel; uniform int uMode; uniform vec4 uV; out vec4 o;
vec4 S(ivec2 p){ return texelFetch(uSrc, clamp(p, ivec2(0), textureSize(uSrc, 0) - 1), 0); }
vec3 toHsl(vec3 c){ float x = max(c.r, max(c.g, c.b)), n = min(c.r, min(c.g, c.b)), l = (x + n) * .5, d = x - n; if (d < 1e-5) return vec3(0., 0., l);
  float h = x == c.r ? mod((c.g - c.b) / d, 6.) : x == c.g ? (c.b - c.r) / d + 2. : (c.r - c.g) / d + 4.; return vec3(h / 6., d / max(1e-5, 1. - abs(2. * l - 1.)), l); }
vec3 toRgb(vec3 h){ vec3 k = clamp(abs(mod(h.x * 6. + vec3(0., 4., 2.), 6.) - 3.) - 1., 0., 1.); return h.z + h.y * (k - .5) * (1. - abs(2. * h.z - 1.)); }
float rnd(vec2 p){ return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453); }
vec4 gauss(ivec2 p, float r){ vec4 s = vec4(0.); float w = 0.; for (int y = -5; y <= 5; y++) for (int x = -5; x <= 5; x++) { float g = exp(-float(x * x + y * y) / 12.); s += g * S(p + ivec2(round(vec2(x, y) * r))); w += g; } return s / w; }
void main(){
  ivec2 p = ivec2(gl_FragCoord.xy); vec4 d = S(p), n = d; vec3 c = d.a > 0. ? d.rgb / d.a : vec3(0.);
  if (uMode == 1) { vec3 h = toHsl(c); h.x = fract(h.x + uV.x + 1.); h.y = clamp(uV.y > 0. ? h.y * (1. + 3. * uV.y) : h.y * (1. + uV.y), 0., 1.); c = toRgb(h); c = uV.z > 0. ? mix(c, vec3(1.), uV.z) : c * (1. + uV.z); }
  else if (uMode == 2) c = (c - .5) * (uV.y > 0. ? 1. + 4. * uV.y : 1. + uV.y) + .5 + uV.x;
  else if (uMode == 3) c = pow(clamp((c - uV.x) / max(uV.y - uV.x, 1e-3), 0., 1.), vec3(1. / max(uV.z, .05)));
  else if (uMode == 4) c = 1. - c;
  else if (uMode == 5) { float k = max(1., uV.x - 1.); c = floor(c * k + .5) / k; }
  else if (uMode == 8) c += (vec3(rnd(vec2(p)), rnd(vec2(p) + 7.1), rnd(vec2(p) + 3.7)) - .5) * uV.x;
  else if (uMode == 9) c += uV.xyz * .5;
  else if (uMode == 10) c = vec3(step(uV.x, dot(c, vec3(.3, .59, .11))));
  if (uMode == 6) n = gauss(p, uV.x);
  else if (uMode == 7) { vec4 g = gauss(p, .5); vec3 q = clamp((d.a > 0. ? d.rgb / d.a : vec3(0.)) + ((d.a > 0. ? d.rgb / d.a : vec3(0.)) - (g.a > 0. ? g.rgb / g.a : vec3(0.))) * uV.x, 0., 1.); n = vec4(q * d.a, d.a); }
  else n = vec4(clamp(c, 0., 1.) * d.a, d.a);
  o = uUseSel ? mix(d, n, texelFetch(uSel, p, 0).a) : n;
}`;

export const COPY_FRAG = `${HEAD}
uniform sampler2D uSrc; uniform ivec2 uOff; out vec4 o;
void main(){ o = texelFetch(uSrc, ivec2(gl_FragCoord.xy) + uOff, 0); }`;

// Resampling copy; uPremul multiplies straight-alpha sources (imported images)
export const SCALE_FRAG = `${HEAD}
in vec2 vUv; uniform sampler2D uSrc; uniform bool uPremul; out vec4 o;
void main(){ o = texture(uSrc, vUv); if (uPremul) o.rgb *= o.a; }`;

export const ANTS = `
float antsEdge(sampler2D t, vec2 uv){ vec2 x = dFdx(uv), y = dFdy(uv); float a = texture(t, uv).a, b = texture(t, uv + x).a, c = texture(t, uv + y).a, d = texture(t, uv - x).a, e = texture(t, uv - y).a;
  float n = min(a, min(min(b, c), min(d, e))), m = max(a, max(max(b, c), max(d, e))); return n < .5 && m >= .5 ? 1. : 0.; }`;
// Clamped Catmull-Rom when a texel is bigger than a screen pixel (no bilinear diamonds, no ringing), normal filtering otherwise
export const SMOOTH = `
vec3 smoothTex(sampler2D t, vec2 uv){
  vec2 size = vec2(textureSize(t, 0)), gx = dFdx(uv) * size, gy = dFdy(uv) * size; vec3 base = texture(t, uv).rgb;
  float foot = min(length(gx), length(gy)), k = 1. - smoothstep(.55, 1., foot);
  if (k <= 0.) return base;
  vec2 p = uv * size, c = floor(p - .5) + .5, f = p - c;
  vec2 w0 = f * (-.5 + f * (1. - .5 * f)), w1 = 1. + f * f * (-2.5 + 1.5 * f), w2 = f * (.5 + f * (2. - 1.5 * f)), w3 = f * f * (-.5 + .5 * f), w12 = w1 + w2;
  vec2 t0 = (c - 1.) / size, t3 = (c + 2.) / size, t12 = (c + w2 / w12) / size;
  vec3 r = textureLod(t, vec2(t0.x, t0.y), 0.).rgb * w0.x * w0.y + textureLod(t, vec2(t12.x, t0.y), 0.).rgb * w12.x * w0.y + textureLod(t, vec2(t3.x, t0.y), 0.).rgb * w3.x * w0.y
         + textureLod(t, vec2(t0.x, t12.y), 0.).rgb * w0.x * w12.y + textureLod(t, t12, 0.).rgb * w12.x * w12.y + textureLod(t, vec2(t3.x, t12.y), 0.).rgb * w3.x * w12.y
         + textureLod(t, vec2(t0.x, t3.y), 0.).rgb * w0.x * w3.y + textureLod(t, vec2(t12.x, t3.y), 0.).rgb * w12.x * w3.y + textureLod(t, vec2(t3.x, t3.y), 0.).rgb * w3.x * w3.y;
  ivec2 q = ivec2(c), m = ivec2(size) - 1;
  vec3 A = texelFetch(t, clamp(q, ivec2(0), m), 0).rgb, B = texelFetch(t, clamp(q + ivec2(1, 0), ivec2(0), m), 0).rgb, C = texelFetch(t, clamp(q + ivec2(0, 1), ivec2(0), m), 0).rgb, D = texelFetch(t, clamp(q + 1, ivec2(0), m), 0).rgb;
  return mix(base, clamp(r, min(min(A, B), min(C, D)), max(max(A, B), max(C, D))), k);
}`;
export const QUAD_FRAG = `${HEAD}
in vec2 vUv; uniform sampler2D uMap, uSel; uniform bool uHas, uUseSel; uniform vec3 uColor; uniform float uTime; out vec4 o;
${ANTS}
${SMOOTH}
void main(){ o = vec4(uHas ? smoothTex(uMap, vUv) : uColor, 1.); if (uUseSel && antsEdge(uSel, vUv) > 0.) o = vec4(vec3(step(.5, fract((gl_FragCoord.x + gl_FragCoord.y) / 10. + uTime))), 1.); }`;
