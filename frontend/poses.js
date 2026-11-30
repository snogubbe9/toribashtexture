// Poses for the tori. The model is 39 rigid parts in a T-pose with no skeleton, so we build one:
// every joint becomes a pivot (at its joint sphere's centre) chained like Toribash's body.
// Model space: +y up, +z front, the tori's right side is -x.
import { Group, Box3, Vector3, Quaternion, Euler, MathUtils } from 'three';

// joint pivot -> parent pivot ('' = root, the groin)
const PIVOTS = {
  Abs: '', Lumbar: 'Abs', Chest: 'Lumbar', Neck: 'Chest',
  R_Pec: 'Chest', R_Shoulder: 'R_Pec', R_Elbow: 'R_Shoulder', R_Wrist: 'R_Elbow',
  L_Pec: 'Chest', L_Shoulder: 'L_Pec', L_Elbow: 'L_Shoulder', L_Wrist: 'L_Elbow',
  R_Glute: '', R_Hip: 'R_Glute', R_Knee: 'R_Hip', R_Ankle: 'R_Knee',
  L_Glute: '', L_Hip: 'L_Glute', L_Knee: 'L_Hip', L_Ankle: 'L_Knee',
};
// body part -> the joint that moves it
const BODY_PARENT = {
  BP_Groin: '', BP_Stomach: 'Abs', BP_Chest: 'Lumbar', BP_Breast: 'Chest', Head: 'Neck',
  BP_R_Pec: 'R_Pec', BP_R_Biceps: 'R_Shoulder', BP_R_Triceps: 'R_Elbow', BP_R_Hand: 'R_Wrist',
  BP_L_Pec: 'L_Pec', BP_L_Biceps: 'L_Shoulder', BP_L_Triceps: 'L_Elbow', BP_L_Hand: 'L_Wrist',
  BP_R_Thigh: 'R_Hip', BP_R_Leg: 'R_Knee', BP_R_Foot: 'R_Ankle',
  BP_L_Thigh: 'L_Hip', BP_L_Leg: 'L_Knee', BP_L_Foot: 'L_Ankle',
};

// Joint rotations in degrees [x, y, z] (order XYZ: z first, then y, then x).
// Right-side joints use the same numbers as the left for a mirror image (converted below).
//   spine/neck x+ = lean forward · shoulder z- (left) = lower arm, y- = arm forward
//   hip x- = leg forward · knee x+ = bend · glute z+ (left) = leg out · ankle x = toes up/down
const L = (o) => o; // readability
export const POSES = {
  tpose:   { name: 'T-pose', joints: {} },
  relaxed: { name: 'Relaxed', joints: L({
    L_Shoulder: [0, -8, -72], L_Elbow: [0, -12, 0], L_Wrist: [0, 0, -6],
    L_Glute: [0, 0, 3], Neck: [4, 0, 0],
  }) },
  guard: { name: 'Guard', joints: L({
    Abs: [6, -10, 0], Lumbar: [4, 0, 0], Neck: [6, 10, 0],
    L_Shoulder: [0, -50, -62], L_Elbow: [0, -128, 0], L_Wrist: [0, 0, 10],
    R_Shoulder: [0, -35, -70], R_Elbow: [0, -125, 0], R_Wrist: [0, 0, 10],
    L_Hip: [-28, 0, 4], L_Knee: [32, 0, 0], L_Ankle: [-6, 0, 0],
    R_Hip: [14, 0, 6], R_Knee: [22, 0, 0], R_Ankle: [-14, 0, 0],
  }) },
  kick: { name: 'Kick', joints: L({
    Abs: [-12, 0, 0], Lumbar: [-6, 0, 0],
    L_Shoulder: [0, -45, -55], L_Elbow: [0, -120, 0],
    R_Shoulder: [0, 20, -40], R_Elbow: [0, -40, 0],
    R_Hip: [-95, 0, 0], R_Knee: [6, 0, 0], R_Ankle: [-30, 0, 0],
    L_Hip: [8, 0, 0], L_Knee: [12, 0, 0],
  }) },
  victory: { name: 'Victory', joints: L({
    Neck: [-14, 0, 0], Lumbar: [-6, 0, 0],
    L_Shoulder: [0, -10, 48], L_Elbow: [0, 0, 12], L_Wrist: [0, 0, 10],
    L_Glute: [0, 0, 9], Abs: [-4, 0, 0],
  }) },
  crouch: { name: 'Crouch', joints: L({
    Abs: [26, 0, 0], Lumbar: [12, 0, 0], Neck: [-18, 0, 0],
    L_Shoulder: [0, -40, -70], L_Elbow: [0, -100, 0],
    L_Hip: [-75, 0, 8], L_Knee: [118, 0, 0], L_Ankle: [-42, 0, 0],
  }) },
};
// Both sides are written in the LEFT side's convention (same numbers = mirror image);
// right-side values are converted here (y and z flip sign). Missing right values copy the left.
for (const p of Object.values(POSES)) {
  const out = {};
  for (const [k, v] of Object.entries(p.joints)) {
    if (k.startsWith('R_')) out[k] = [v[0], -v[1], -v[2]];
    else out[k] = v;
  }
  for (const [k, v] of Object.entries(p.joints)) {
    if (!k.startsWith('L_')) continue;
    const r = 'R_' + k.slice(2);
    if (!(r in p.joints)) out[r] = [v[0], -v[1], -v[2]];
  }
  p.joints = out;
}
export const POSE_IDS = Object.keys(POSES);
export const JOINT_NAMES = Object.keys(PIVOTS);
/** Which joint moves a given mesh (joint meshes move themselves). */
export const jointForMesh = (name) => (name in PIVOTS ? name : BODY_PARENT[name] || '');
/** Pose data in "left convention" (what the editor shows) <-> real rotations. */
export const toReal = (j, v) => (j.startsWith('R_') ? [v[0], -v[1], -v[2]] : v);
export const fromReal = toReal;   // the conversion is its own inverse

/**
 * Build the rig on a loaded model (meshes named after Toribash parts).
 * Returns { setPose(id, animate), update(dt) -> bool still moving }.
 */
export function buildRig(model) {
  model.updateMatrixWorld(true);
  const meshes = {};
  model.traverse((o) => { if (o.isMesh) meshes[o.name] = o; });
  if (!meshes.BP_Groin || !meshes.Neck) return null;

  const root = new Group(); root.name = 'rig-root';
  model.add(root);
  const pivots = {};
  const center = (m) => new Box3().setFromObject(m).getCenter(new Vector3());
  // Create pivots parent-first so world positions resolve correctly
  const order = Object.keys(PIVOTS).sort((a, b) => depth(a) - depth(b));
  function depth(j) { let d = 0; for (let p = PIVOTS[j]; p; p = PIVOTS[p]) d++; return d; }
  for (const j of order) {
    if (!meshes[j]) continue;
    const g = new Group(); g.name = 'pivot-' + j;
    const parent = PIVOTS[j] ? pivots[PIVOTS[j]] : root;
    parent.updateMatrixWorld(true);
    g.position.copy(parent.worldToLocal(center(meshes[j])));
    parent.add(g);
    g.updateMatrixWorld(true);
    pivots[j] = g;
  }
  // Re-parent meshes, keeping their world placement
  for (const [name, m] of Object.entries(meshes)) {
    const owner = name in PIVOTS ? name : BODY_PARENT[name];
    const target = owner ? pivots[owner] : root;
    if (target) target.attach(m);
  }
  root.updateMatrixWorld(true);
  const restMinY = new Box3().setFromObject(root).min.y;

  const from = {}, to = {};
  for (const j of Object.keys(pivots)) { from[j] = new Quaternion(); to[j] = new Quaternion(); }
  let t = 1;
  const e = new Euler(0, 0, 0, 'XYZ');
  const groundAfter = () => {
    root.position.y = 0; root.updateMatrixWorld(true);
    root.position.y = restMinY - new Box3().setFromObject(root).min.y;   // keep the lowest point on the floor
  };

  const target = {};   // joint -> real [x,y,z] degrees of the current target pose
  const applyTargets = (joints, animate) => {
    for (const [j, g] of Object.entries(pivots)) {
      from[j].copy(g.quaternion);
      const r = joints[j] || [0, 0, 0];
      target[j] = [...r];
      e.set(MathUtils.degToRad(r[0]), MathUtils.degToRad(r[1]), MathUtils.degToRad(r[2]), 'XYZ');
      to[j].setFromEuler(e);
    }
    t = animate ? 0 : 1;
    if (!animate) { for (const [j, g] of Object.entries(pivots)) g.quaternion.copy(to[j]); groundAfter(); }
  };

  return {
    pivots,
    /** Apply real joint rotations {J: [x,y,z]} */
    setJoints(joints, animate = true) { applyTargets(joints, animate); },
    /** Current target rotations (real) */
    getJoints() { return Object.fromEntries(Object.entries(target).filter(([, v]) => v.some((x) => Math.abs(x) > 0.01))); },
    /** Change one joint instantly (editor sliders) */
    setJoint(j, r) {
      const g = pivots[j]; if (!g) return;
      target[j] = [...r];
      e.set(MathUtils.degToRad(r[0]), MathUtils.degToRad(r[1]), MathUtils.degToRad(r[2]), 'XYZ');
      to[j].setFromEuler(e); g.quaternion.copy(to[j]); from[j].copy(to[j]);
      groundAfter();
    },
    setPose(id, animate = true) {
      const pose = POSES[id] || POSES.tpose;
      return applyTargets(pose.joints, animate);
    },
    update(dt) {
      if (t >= 1) return false;
      t = Math.min(1, t + dt / 0.45);
      const k = t < .5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2;   // ease in-out
      for (const [j, g] of Object.entries(pivots)) g.quaternion.slerpQuaternions(from[j], to[j], k);
      groundAfter();
      return true;
    },
  };
}

const KEY = 'tb-pose';
export const loadPosePref = () => { try { const v = localStorage.getItem(KEY); return POSES[v] ? v : 'tpose'; } catch { return 'tpose'; } };
export const savePosePref = (id) => { try { localStorage.setItem(KEY, id); } catch {} };

// ---------------------------------------------------------------- custom poses (saved in this browser)
const CKEY = 'tb-custom-poses';
export function loadCustomPoses() {
  try { const a = JSON.parse(localStorage.getItem(CKEY) || '[]'); return Array.isArray(a) ? a.filter((p) => p && p.id && p.joints) : []; } catch { return []; }
}
export function saveCustomPoses(list) { try { localStorage.setItem(CKEY, JSON.stringify(list.slice(0, 30))); } catch {} }

/** Compact, URL-safe encoding of a pose (real rotations, whole degrees). */
export function encodePose(joints) {
  const parts = Object.entries(joints).map(([j, v]) => j + ':' + v.map((x) => Math.round(x)).join(','));
  return btoa(parts.join(';')).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}
export function decodePose(str) {
  try {
    const txt = atob(str.replace(/-/g, '+').replace(/_/g, '/'));
    const out = {};
    for (const part of txt.split(';')) {
      const [j, vals] = part.split(':');
      if (!(j in PIVOTS)) continue;
      const v = vals.split(',').map(Number);
      if (v.length === 3 && v.every((x) => Number.isFinite(x) && Math.abs(x) <= 360)) out[j] = v;
    }
    return Object.keys(out).length ? out : null;
  } catch { return null; }
}
