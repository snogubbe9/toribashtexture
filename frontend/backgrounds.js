// Animated shader backgrounds for the 3D viewer. Drawn as a full-screen quad before the model.
import { Scene, OrthographicCamera, Mesh, PlaneGeometry, ShaderMaterial, Vector2 } from 'three';

const COMMON = /* glsl */`
precision highp float;
uniform float uTime; uniform vec2 uRes; varying vec2 vUv;
float hash(vec2 p){ p = fract(p*vec2(123.34, 456.21)); p += dot(p, p+45.32); return fract(p.x*p.y); }
float noise(vec2 p){ vec2 i=floor(p), f=fract(p); vec2 u=f*f*(3.-2.*f);
  return mix(mix(hash(i),hash(i+vec2(1,0)),u.x), mix(hash(i+vec2(0,1)),hash(i+vec2(1,1)),u.x), u.y); }
float fbm(vec2 p){ float v=0., a=.5; for(int i=0;i<5;i++){ v+=a*noise(p); p*=2.03; a*=.5; } return v; }
vec2 aspectUv(){ vec2 p = vUv - .5; p.x *= uRes.x / uRes.y; return p; }
float vignette(){ vec2 q = vUv - .5; return smoothstep(.95, .25, length(q)); }
`;

// Perspective floor grid used by a few backgrounds (returns line intensity)
const GRID = /* glsl */`
float floorGrid(vec2 p, float horizon, float speed, float density){
  float y = horizon - p.y; if (y <= 0.) return 0.;
  float z = 1. / y;
  vec2 g = vec2(p.x * z, z + uTime * speed) * density;
  vec2 d = abs(fract(g) - .5) / fwidth(g);
  float l = 1. - min(min(d.x, d.y), 1.);
  return l * smoothstep(0., .25, y) * smoothstep(1.2, .0, y);
}`;

export const BACKGROUNDS = [
  { id: 'studio', name: 'Studio', frag: `
    void main(){ vec2 p = aspectUv();
      vec3 c = mix(vec3(.17,.175,.20), vec3(.07,.075,.085), smoothstep(0., .75, length(p - vec2(0., .08))));
      c += (hash(vUv*uRes) - .5) * .012;                      // de-banding
      gl_FragColor = vec4(c, 1.); }` },
  { id: 'dojo', name: 'Dojo', frag: GRID + `
    void main(){ vec2 p = aspectUv();
      vec3 c = mix(vec3(.24,.06,.06), vec3(.05,.02,.02), smoothstep(0., .8, length(p - vec2(0., .12))));
      c += vec3(.85,.2,.18) * floorGrid(p, -.08, .0, 3.) * .35;
      c += (hash(vUv*uRes) - .5) * .012;
      gl_FragColor = vec4(c * vignette() * 1.1, 1.); }` },
  { id: 'aurora', name: 'Aurora', frag: `
    void main(){ vec2 p = aspectUv(); float t = uTime * .06;
      vec3 c = vec3(.02,.03,.06);
      for (int i = 0; i < 3; i++) { float fi = float(i);
        float band = p.y - .12 + .18*fi - .15*fbm(vec2(p.x*1.6 + t*(1.+fi*.4), fi*3.1 + t));
        float glow = exp(-abs(band) * 14.) * (.55 - fi*.12);
        c += glow * mix(vec3(.1,.9,.6), vec3(.5,.3,1.), fi/2.); }
      c += (hash(vUv*uRes) - .5) * .012;
      gl_FragColor = vec4(c * vignette(), 1.); }` },
  { id: 'nebula', name: 'Nebula', frag: `
    void main(){ vec2 p = aspectUv(); float t = uTime * .02;
      float n = fbm(p*2.2 + vec2(t, -t*.6)); float m = fbm(p*3.5 - vec2(t*.7, t) + n);
      vec3 c = mix(vec3(.02,.01,.05), vec3(.35,.08,.45), smoothstep(.35,.9,n));
      c = mix(c, vec3(.08,.25,.6), smoothstep(.45,1.,m) * .7);
      vec2 g = floor(vUv * uRes / 3.); float s = hash(g);
      c += step(.997, s) * (.6 + .4*sin(uTime*2. + s*50.));     // twinkling stars
      gl_FragColor = vec4(c * vignette(), 1.); }` },
  { id: 'synthwave', name: 'Synthwave', frag: GRID + `
    void main(){ vec2 p = aspectUv();
      vec3 sky = mix(vec3(.55,.1,.45), vec3(.05,.02,.12), smoothstep(-.05, .5, p.y));
      vec2 sp = p - vec2(0., .1); float sun = smoothstep(.22, .215, length(sp));
      float stripes = step(.0, sin((sp.y + uTime*.02) * 70.)) + step(.02, sp.y);
      sky = mix(sky, mix(vec3(1.,.35,.45), vec3(1.,.85,.35), smoothstep(-.2,.2,sp.y)), sun * min(stripes, 1.));
      vec3 c = p.y > -.08 ? sky : vec3(.04,.01,.08);
      c += vec3(1.,.25,.8) * floorGrid(p, -.08, .25, 2.5) * .9;
      gl_FragColor = vec4(c * vignette(), 1.); }` },
  { id: 'embers', name: 'Embers', frag: `
    void main(){ vec2 p = aspectUv();
      vec3 c = mix(vec3(.3,.07,.02), vec3(.03,.01,.01), smoothstep(-.6, .5, p.y));
      for (int i = 0; i < 3; i++) { float fi = float(i); float sc = 9. + fi*7.;
        vec2 q = p * sc + vec2(0., -uTime * (.6 + fi*.35)); vec2 id = floor(q); vec2 f = fract(q) - .5;
        float r = hash(id + fi*17.); vec2 o = vec2(hash(id + 3.1) - .5, hash(id + 7.7) - .5) * .6;
        float spark = smoothstep(.09, .0, length(f - o)) * step(.82, r);
        c += spark * vec3(1., .55, .2) * (1.2 - fi*.3) * smoothstep(.6, -.4, p.y); }
      gl_FragColor = vec4(c * vignette(), 1.); }` },
  { id: 'void', name: 'Black', frag: `void main(){ gl_FragColor = vec4(0.,0.,0.,1.); }` },
  { id: 'light', name: 'Light', frag: `
    void main(){ vec2 p = aspectUv();
      vec3 c = mix(vec3(.96), vec3(.80,.81,.83), smoothstep(0., .8, length(p - vec2(0., .08))));
      c += (hash(vUv*uRes) - .5) * .01;
      gl_FragColor = vec4(c, 1.); }` },
];
export const BG_IDS = BACKGROUNDS.map((b) => b.id);
export const DEFAULT_BG = 'studio';

const VERT = `varying vec2 vUv; void main(){ vUv = uv; gl_Position = vec4(position.xy, 0., 1.); }`;

export class Background {
  constructor() {
    this.scene = new Scene();
    this.camera = new OrthographicCamera(-1, 1, 1, -1, 0, 1);
    this.uniforms = { uTime: { value: 0 }, uRes: { value: new Vector2(1, 1) } };
    this.mats = {};
    this.mesh = new Mesh(new PlaneGeometry(2, 2));
    this.mesh.frustumCulled = false;
    this.scene.add(this.mesh);
    this.set(DEFAULT_BG);
  }
  material(id) {
    if (!this.mats[id]) {
      const def = BACKGROUNDS.find((b) => b.id === id) || BACKGROUNDS[0];
      this.mats[id] = new ShaderMaterial({ vertexShader: VERT, fragmentShader: COMMON + def.frag, uniforms: this.uniforms, depthTest: false, depthWrite: false });
    }
    return this.mats[id];
  }
  set(id) { this.id = BG_IDS.includes(id) ? id : DEFAULT_BG; this.mesh.material = this.material(this.id); }
  render(renderer, seconds) {
    renderer.getDrawingBufferSize(this.uniforms.uRes.value);
    this.uniforms.uTime.value = seconds;
    renderer.render(this.scene, this.camera);
  }
}

// Visitor preference: '' = use the artist's pick
const KEY = 'tb-bg';
export const loadBgPref = () => { try { return localStorage.getItem(KEY) || ''; } catch { return ''; } };
export const saveBgPref = (id) => { try { id ? localStorage.setItem(KEY, id) : localStorage.removeItem(KEY); } catch {} };
