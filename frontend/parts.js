// Toribash body parts and joints (= mesh names in tori.glb) and filename auto-detection.

export const BODY = [
  'Head', 'BP_Breast', 'BP_Chest', 'BP_Stomach', 'BP_Groin',
  'BP_R_Pec', 'BP_L_Pec', 'BP_R_Biceps', 'BP_L_Biceps', 'BP_R_Triceps', 'BP_L_Triceps',
  'BP_R_Hand', 'BP_L_Hand', 'BP_R_Thigh', 'BP_L_Thigh', 'BP_R_Leg', 'BP_L_Leg', 'BP_R_Foot', 'BP_L_Foot',
];
export const JOINTS = [
  'Neck', 'Chest', 'Lumbar', 'Abs', 'R_Pec', 'L_Pec', 'R_Shoulder', 'L_Shoulder', 'R_Elbow', 'L_Elbow',
  'R_Wrist', 'L_Wrist', 'R_Glute', 'L_Glute', 'R_Hip', 'L_Hip', 'R_Knee', 'L_Knee', 'R_Ankle', 'L_Ankle',
];
export const ALL = [...BODY, ...JOINTS];
export const isBodyPart = (name) => name === 'Head' || name.startsWith('BP_');

/** Human label, e.g. BP_R_Thigh -> "Right thigh", L_Pec -> "Left pec (joint)" */
export function label(part) {
  const body = isBodyPart(part);
  let s = part.replace(/^BP_/, '');
  s = s.replace(/^R_/, 'Right ').replace(/^L_/, 'Left ').replace(/_/g, ' ');
  s = s.charAt(0) + s.slice(1).toLowerCase();
  if (!body && ['Chest', 'Right pec', 'Left pec'].includes(s)) s += ' (joint)';
  return s;
}

// Game texture file names (head.tga, r_thigh.tga, ...) plus older site keys -> mesh name.
const NAMES = {
  head: 'Head', breast: 'BP_Breast', chest: 'BP_Chest', body: 'BP_Chest', stomach: 'BP_Stomach', groin: 'BP_Groin',
  r_pecs: 'BP_R_Pec', l_pecs: 'BP_L_Pec', r_biceps: 'BP_R_Biceps', l_biceps: 'BP_L_Biceps',
  r_triceps: 'BP_R_Triceps', l_triceps: 'BP_L_Triceps', r_hand: 'BP_R_Hand', l_hand: 'BP_L_Hand',
  r_thigh: 'BP_R_Thigh', l_thigh: 'BP_L_Thigh', r_leg: 'BP_R_Leg', l_leg: 'BP_L_Leg', r_foot: 'BP_R_Foot', l_foot: 'BP_L_Foot',
  neck: 'Neck', lumbar: 'Lumbar', abs: 'Abs', jointchest: 'Chest', chestjoint: 'Chest', chest_joint: 'Chest', joint_chest: 'Chest',
  r_pec: 'R_Pec', l_pec: 'L_Pec', r_shoulder: 'R_Shoulder', l_shoulder: 'L_Shoulder', r_elbow: 'R_Elbow', l_elbow: 'L_Elbow',
  r_wrist: 'R_Wrist', l_wrist: 'L_Wrist', r_glute: 'R_Glute', l_glute: 'L_Glute', r_hip: 'R_Hip', l_hip: 'L_Hip',
  r_knee: 'R_Knee', l_knee: 'L_Knee', r_ankle: 'R_Ankle', l_ankle: 'L_Ankle',
};
const EXACT = Object.fromEntries(ALL.map((p) => [p.toLowerCase(), p]));

/** Guess the part from a file name. Returns a mesh name or '' when unknown. */
export function detectPart(filename) {
  let raw = String(filename).replace(/\.[a-z0-9]+$/i, '');
  // Exact site naming wins (BP_R_Thigh.png, L_Elbow.jpg). Plain "chest" is the game's body-part file,
  // so only a capital "Chest" means the chest joint (same rule as the old uploader).
  if (raw === 'Chest') return 'Chest';
  if (EXACT[raw.toLowerCase()] && !NAMES[raw.toLowerCase()]) return EXACT[raw.toLowerCase()];
  let s = raw.toLowerCase()
    .replace(/\s*\(\d+\)$/, '')                               // "head (1)"
    .replace(/[\s.\-]+/g, '_')
    .replace(/^(tex|texture|tori|uke)_+/, '')
    .replace(/_+(tex|texture|final|copy|new|\d+)$/g, '')
    .replace(/^right_?/, 'r_').replace(/^left_?/, 'l_')
    .replace(/^(r|l)(?=[a-z])/, (m) => m)                     // keep e.g. "rhand" for the check below
    .replace(/__+/g, '_');
  // "rhand" / "lthigh" -> "r_hand" / "l_thigh"
  if (!NAMES[s] && /^[rl][a-z]+$/.test(s) && NAMES[s[0] + '_' + s.slice(1)]) s = s[0] + '_' + s.slice(1);
  // Explicit prefixes: bp_* = body part, j_* = joint
  if (s.startsWith('bp_')) {
    const rest = s.slice(3);
    const hit = EXACT['bp_' + rest] || NAMES[rest] || NAMES[rest + 's'];
    if (hit && isBodyPart(hit)) return hit;
    if (rest === 'body') return 'BP_Chest';
  }
  if (s.startsWith('j_')) {
    const rest = s.slice(2);
    if (rest === 'chest') return 'Chest';
    const hit = NAMES[rest] || EXACT[rest];
    if (hit && !isBodyPart(hit)) return hit;
  }
  return NAMES[s] || '';
}
