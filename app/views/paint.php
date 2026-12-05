<?php
$ico = fn(string $d) => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$tools = [
    'brush'      => ['Brush', 'B', '<path d="M20 4L10 14M14 4l6 0 0 6"/><path d="M9 13c-3 0-4 2-4 4s-1 3-2 3c5 1 9 0 9-4 0-2-1-3-3-3z"/>'],
    'eraser'     => ['Eraser', 'E', '<path d="M4 15l9-10 7 6-8 9H8z"/><path d="M9 10l7 6M4 20h16"/>'],
    'fill'       => ['Fill', 'G', '<path d="M4 12l8-8 8 8-8 8z"/><path d="M4 12h16M21 16s1.500 2 1.500 3a1.500 1.500 0 0 1-3 0c0-1 1.500-3 1.500-3z"/>'],
    'pick'       => ['Pick', 'I', '<path d="M4 20l1-4 9-9 3 3-9 9zM13 6l2-2 5 5-2 2z"/>'],
    'smudge'     => ['Smudge', 'S', '<path d="M4 18c4 0 5-6 8-6s3 4 8 2"/><circle cx="7" cy="7" r="3"/>'],
    'blur'       => ['Blur', 'U', '<path d="M12 3c4 5 6 8 6 11a6 6 0 0 1-12 0c0-3 2-6 6-11z"/>'],
    'clone'      => ['Clone', 'C', '<rect x="4" y="4" width="11" height="11"/><rect x="9" y="9" width="11" height="11"/>'],
    'dodge'      => ['Lighten', 'D', '<circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>'],
    'burn'       => ['Darken', 'N', '<path d="M20 14.500A8 8 0 0 1 9.500 4a8 8 0 1 0 10.500 10.500z"/>'],
    'select'     => ['Select', 'Q', '<path d="M12 4c5 0 8 2.500 8 6s-3 6-8 6c-2 0-3 1-3 2.500S7 21 5 20M4 10c0-3.500 3-6 8-6M4 10c0 2 1.500 4 4 5" stroke-dasharray="3 2.500"/>'],
    'transform'  => ['Transform (2D)', 'T', '<rect x="5" y="5" width="14" height="14"/><path d="M3 3h4v4H3zM17 3h4v4h-4zM3 17h4v4H3zM17 17h4v4h-4z" fill="currentColor"/>'],
    'shape'      => ['Shape', 'J', '<rect x="3" y="8" width="11" height="11"/><circle cx="15" cy="9" r="6"/>'],
    'gradient'   => ['Gradient', 'K', '<rect x="3" y="5" width="18" height="14"/><path d="M7 5v14M11 5v14M14 5v14M16.500 5v14"/>'],
    'hand'       => ['Move view', 'H', '<path d="M12 3v18M3 12h18M12 3l-3 3M12 3l3 3M12 21l-3-3M12 21l3-3M3 12l3-3M3 12l3 3M21 12l-3-3M21 12l-3 3"/>'],
    'turn'       => ['Turn model', 'R', '<path d="M21 12a9 9 0 1 1-3-6.700"/><path d="M21 4v5h-5"/>'],
    'desaturate' => ['Desaturate', '', '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 0 0 16z" fill="currentColor"/>'],
];
$slider = fn(string $k, string $label, $min, $max, $step = '0.01', string $for = '') => '<label class="ps-slider"' . ($for ? ' data-for="' . $for . '"' : '') . '><span>' . $label . '</span><input type="range" data-set="' . $k . '" min="' . $min . '" max="' . $max . '" step="' . $step . '"><output></output></label>';
$check = fn(string $k, string $label) => '<label class="ps-check"><input type="checkbox" data-set="' . $k . '"> ' . $label . '</label>';
?>
<div class="ps" data-paint>
  <h1 class="sr-only">Paint Studio</h1>
  <div class="ps-top">
    <div class="ps-group ps-files">
      <button type="button" class="ps-btn" data-act="new">New</button>
      <label class="ps-btn">Open<input type="file" data-open accept=".ttpaint" hidden></label>
      <button type="button" class="ps-btn" data-act="save">Save</button>
      <label class="ps-btn">Import<input type="file" data-import multiple accept=".png,.jpg,.jpeg,.webp,.tga" hidden></label>
      <button type="button" class="ps-btn" data-act="export">Export</button>
      <button type="button" class="ps-btn" data-act="shot" title="Save a transparent picture of the model (Shift+click copies it)">Screenshot</button>
      <button type="button" class="ps-btn ps-btn-red" data-act="publish">Publish</button>
    </div>
    <div class="ps-group">
      <button type="button" class="ps-btn" data-act="undo" disabled>Undo</button>
      <button type="button" class="ps-btn" data-act="redo" disabled>Redo</button>
    </div>
    <div class="ps-group" role="group" aria-label="View">
      <button type="button" class="ps-btn" data-view="3d">3D</button><button type="button" class="ps-btn" data-view="split">Split</button><button type="button" class="ps-btn" data-view="2d">2D</button>
    </div>
    <div class="ps-group ps-quick">
      <select data-adjust aria-label="Adjustments"></select>
      <?= $slider('size', 'Size', '0', '1', '0.001') ?><?= $slider('opacity', 'Opacity', '0.01', '1') ?><?= $slider('flow', 'Flow', '0.01', '1') ?>
    </div>
    <div class="ps-group ps-right"><button type="button" class="ps-btn" data-act="focus" aria-pressed="false" title="Give the model the whole page (Z)">Hide UI</button><button type="button" class="ps-btn" data-act="help">Help</button><button type="button" class="ps-btn ps-panel-btn" data-toggle-panel>Panels</button></div>
  </div>
  <div class="ps-opts">
    <div class="ps-group" data-for="brush eraser smudge blur clone dodge burn desaturate">
      <?= $check('line', 'Line (L)') ?>
      <span data-if="line=true" class="ps-group"><?= $check('chain', 'Continue from B') ?></span>
      <i></i><label class="ps-mini">Stabilizer <select data-set="stab"><option value="off">Off</option><option value="smooth">Smooth</option><option value="rope">Rope</option></select></label>
      <span data-if="stab=smooth" class="ps-group"><?= $slider('steady', 'Strength', '0', '1') ?></span>
      <span data-if="stab=rope" class="ps-group"><?= $slider('rope', 'Length', '4', '150', '1') ?></span>
      <span data-if="stab=smooth rope" class="ps-group"><?= $check('catchUp', 'Catch up at the end') ?></span>
    </div>
    <div class="ps-group" data-for="select">
      <label class="ps-mini">Select <select data-set="selMode"><option value="lasso">Lasso</option><option value="polygon">Polygon lasso</option><option value="rect">Rectangle</option><option value="ellipse">Ellipse</option><option value="wand">Magic wand</option><option value="island">UV island</option><option value="part">Whole part</option></select></label>
      <label class="ps-mini">Mode <select data-set="selOp"><option value="0">New</option><option value="1">Add (Shift)</option><option value="2">Subtract (Alt)</option><option value="3">Intersect</option></select></label>
    </div>
    <div class="ps-group" data-for="fill"><label class="ps-mini">Fill <select data-set="fillMode"><option value="part">Whole part</option><option value="island">UV island</option><option value="similar">Similar colors</option></select></label></div>
    <div data-for="select"><span class="ps-group" data-if="selMode=wand"><?= $slider('tol', 'Tolerance', '0', '1') ?><?= $check('contiguous', 'Connected only') ?></span></div>
    <div data-for="fill"><span class="ps-group" data-if="fillMode=similar"><?= $slider('tol', 'Tolerance', '0', '1') ?><?= $check('contiguous', 'Connected only') ?></span></div>
    <div class="ps-group" data-for="select">
      <i></i><?php foreach (['all' => 'All', 'none' => 'None', 'invert' => 'Invert', 'feather' => 'Feather', 'grow' => 'Grow', 'shrink' => 'Shrink'] as $k => $l): ?><button type="button" class="ps-btn" data-sel="<?= $k ?>"><?= $l ?></button><?php endforeach ?>
      <?= $slider('selPx', 'By', '1', '32', '1') ?><i></i>
      <?php foreach (['copy' => 'Copy', 'cut' => 'Cut', 'paste' => 'Paste', 'fill' => 'Fill', 'clear' => 'Clear'] as $k => $l): ?><button type="button" class="ps-btn" data-sel="<?= $k ?>"><?= $l ?></button><?php endforeach ?>
      <button type="button" class="ps-btn" data-xf="start">Transform</button>
    </div>
    <div class="ps-group" data-for="shape">
      <label class="ps-mini">Shape <select data-set="shape"><option value="rect">Rectangle</option><option value="ellipse">Ellipse</option></select></label><?= $check('shapeFill', 'Filled') ?>
    </div>
    <div class="ps-group" data-for="gradient">
      <label class="ps-mini">Type <select data-set="gradient"><option value="linear">Linear</option><option value="radial">Radial</option></select></label>
      <label class="ps-mini">To <select data-set="gradTo"><option value="transparent">Transparent</option><option value="color2">Second color</option></select></label>
    </div>
    <div class="ps-group" data-for="shape gradient"><?= $check('allParts', 'Across all parts') ?></div>
    <div class="ps-group" data-for="transform">
      <?php foreach (['ok' => 'Apply (Enter)', 'no' => 'Cancel (Esc)', 'fliph' => 'Flip horizontal', 'flipv' => 'Flip vertical', 'rot' => 'Rotate 90°'] as $k => $l): ?><button type="button" class="ps-btn" data-xf="<?= $k ?>"><?= $l ?></button><?php endforeach ?>
      <span class="muted">Drag inside to move, corners to scale (Shift = free), the top dot to rotate.</span>
    </div>
    <div class="ps-group" data-for="brush eraser blur dodge burn desaturate select shape">
      <i></i><span class="ps-mini">Symmetry</span><?= $check('symmetry', 'Left/right (M)') . $check('symFb', 'Front/back') . $check('symUd', 'Up/down') ?>
      <?= $slider('symRadial', 'Radial', '1', '12', '1') ?>
      <label class="ps-mini">Axis <select data-set="symAxis"><option value="y">Vertical</option><option value="x">Sideways</option><option value="z">Forward</option></select></label>
    </div>
  </div>

  <div class="ps-mid">
    <div class="ps-tools" role="group" aria-label="Tools">
      <?php foreach ($tools as $id => [$name, $k, $d]): ?>
      <button type="button" data-tool="<?= $id ?>" aria-pressed="false" title="<?= e($name . ($k ? " ($k)" : '')) ?>"><?= $ico($d) ?><span><?= e($name) ?></span></button>
      <?php endforeach ?>
    </div>

    <div class="ps-stage" data-stage>
      <canvas></canvas>
      <div class="ps-overlay"><img data-stencil alt="" hidden><canvas data-over></canvas></div>
      <div class="ps-nav" data-nav-pad role="group" aria-label="Camera">
        <button type="button" data-step-nav="up" aria-label="Move camera up">▲</button>
        <div><button type="button" data-step-nav="left" aria-label="Move camera left">◀</button><button type="button" data-nav="pan" title="Drag to move the view">Move</button><button type="button" data-step-nav="right" aria-label="Move camera right">▶</button></div>
        <button type="button" data-step-nav="down" aria-label="Move camera down">▼</button>
        <div><button type="button" data-nav="orbit" title="Drag to turn">Turn</button><button type="button" data-nav="zoom" title="Drag to zoom">Zoom</button></div>
      </div>
      <div class="ps-adj" data-adj hidden>
        <h2 data-adj-title></h2><div data-adj-sliders></div>
        <label class="ps-check"><input type="checkbox" data-adj-part> Only the selected part</label>
        <div class="ps-row"><button type="button" class="ps-btn ps-btn-red" data-adj-ok>Apply</button><button type="button" class="ps-btn" data-adj-no>Cancel</button></div>
      </div>
      <div class="ps-splitter" data-splitter hidden></div>
      <div class="ps-cursor" data-cursor hidden></div>
      <div class="ps-part" data-part-label hidden><select data-part-select aria-label="Part shown in the 2D view"></select></div>
      <p class="ps-status" data-status>Loading the tori…</p>
      <p class="ps-space" data-space-hint hidden>Drag: move · <b>Ctrl</b> zoom · <b>Shift</b> rotate</p>
      <p class="ps-toast" data-toast role="status"></p>
    </div>

    <aside class="ps-panel" aria-label="Panels">
      <div class="ps-tabs" role="tablist">
        <button type="button" role="tab" data-tab="color" aria-selected="true">Color</button>
        <button type="button" role="tab" data-tab="brush" aria-selected="false">Brush</button>
        <button type="button" role="tab" data-tab="layers" aria-selected="false">Layers</button>
        <button type="button" role="tab" data-tab="parts" aria-selected="false">Parts</button>
      </div>

      <section data-panel="color">
        <canvas class="ps-sv" data-sv width="256" height="180" aria-label="Saturation and brightness"></canvas>
        <input class="ps-hue" type="range" data-hue min="0" max="360" step="1" aria-label="Hue">
        <div class="ps-row"><span class="ps-swatch" data-fg></span><button type="button" class="ps-swatch" data-bg aria-label="Second color"></button><button type="button" class="ps-btn" data-swap title="Swap (X)">Swap</button><input class="ps-hex" data-hexin maxlength="7" aria-label="Hex colour"></div>
        <div class="ps-recent" data-recent></div>
        <h2>Base colors</h2>
        <div class="ps-row"><label class="ps-check"><input type="color" data-base="body"> Body</label><label class="ps-check"><input type="color" data-base="joint"> Joints</label></div>
        <h2>Stencil</h2>
        <div class="ps-row"><label class="ps-btn">Load image<input type="file" data-st-file accept="image/*" hidden></label>
          <button type="button" class="ps-btn ps-st" data-st-move aria-pressed="false">Move</button><button type="button" class="ps-btn ps-st" data-st-off>Remove</button></div>
        <div class="ps-row"><button type="button" class="ps-btn ps-st" data-st-stamp>Stamp once</button><button type="button" class="ps-btn" data-st-text>Text</button><select data-st-font aria-label="Text font"><option value="Inter, sans-serif">Plain</option><option value="Badaboom, sans-serif">Comic</option><option value="Georgia, serif">Serif</option></select></div>
        <label class="ps-slider"><span>Use as</span><select data-st-mode><option value="color">Image colors</option><option value="mask">Mask (brush color)</option></select></label>
        <label class="ps-slider"><span>Visibility</span><input type="range" data-st-shade min="0" max="1" step="0.05" value="0.4"></label>
      </section>

      <section data-panel="brush" hidden>
        <div class="ps-presets" data-presets></div>
        <div class="ps-tips" data-tips></div>
        <button type="button" class="ps-btn" data-save-brush>Save brush</button>
        <label class="ps-btn">Custom tip<input type="file" data-tip-file accept="image/*" hidden></label>
        <?= $slider('hardness', 'Hardness', '0', '1') . $slider('spacing', 'Spacing', '0.03', '1.5') . $slider('roundness', 'Roundness', '0.1', '1') . $slider('angle', 'Angle', '0', '360', '1') . $slider('scatter', 'Scatter', '0', '1') ?>
        <label class="ps-slider"><span>Rotation</span><select data-set="rotate"><option value="fixed">Fixed</option><option value="follow">Follow stroke</option><option value="random">Random</option><option value="tilt">Pen tilt</option></select></label>
        <?= $slider('blur', 'Blur amount', '0.5', '4', '0.1', 'blur') ?>
        <h2>Pen pressure</h2>
        <?= $check('pSize', 'Changes size') . $check('pFlow', 'Changes flow') . $slider('pCurve', 'Curve', '0.3', '3', '0.05') ?>
        <h2>Projection</h2>
        <?= $check('lockPart', 'Only the selected part') . $check('through', 'Paint through (hidden sides too)') ?>
      </section>

      <section data-panel="layers" hidden>
        <div class="ps-row"><label class="ps-slider ps-grow"><span>Blend</span><select data-l-blend></select></label></div>
        <label class="ps-slider"><span>Opacity</span><input type="range" data-l-op min="0" max="1" step="0.01"><output data-l-op-out></output></label>
        <label class="ps-check"><input type="checkbox" data-l-alpha> Lock transparency</label>
        <label class="ps-check"><input type="checkbox" data-l-clip> Clip to the layer below</label>
        <ul class="ps-layers" data-layers></ul>
        <div class="ps-row ps-wrap">
          <button type="button" class="ps-btn" data-l="add">Add</button><button type="button" class="ps-btn" data-l="dup">Duplicate</button><button type="button" class="ps-btn" data-l="merge">Merge down</button>
          <button type="button" class="ps-btn" data-l="up">Up</button><button type="button" class="ps-btn" data-l="down">Down</button><button type="button" class="ps-btn" data-l="clear">Clear</button><button type="button" class="ps-btn" data-l="delete">Delete</button>
          <button type="button" class="ps-btn" data-l="mergevis">Merge visible</button><button type="button" class="ps-btn" data-l="flatten">Flatten</button><button type="button" class="ps-btn" data-l="stamp" title="New layer with everything visible">Stamp visible</button>
          <button type="button" class="ps-btn" data-l="mask">Add mask</button><button type="button" class="ps-btn" data-l="maskapply" hidden>Apply mask</button><button type="button" class="ps-btn" data-l="maskdel" hidden>Delete mask</button>
        </div>
        <h2>History</h2>
        <ol class="ps-history" data-history></ol>
      </section>

      <section data-panel="parts" hidden>
        <div class="ps-row ps-wrap"><button type="button" class="ps-btn" data-show="all">Show all</button><button type="button" class="ps-btn" data-show="one">Isolate</button><button type="button" class="ps-btn" data-show="body">Body</button><button type="button" class="ps-btn" data-show="joints">Joints</button></div>
        <div class="ps-row ps-wrap"><button type="button" class="ps-btn" data-focus>Focus</button><button type="button" class="ps-btn" data-clear-part>Clear part</button></div>
        <label class="ps-slider"><span>Pose</span><select data-pose-select></select></label>
        <div class="ps-row ps-wrap"><?php foreach (['front', 'back', 'left', 'right', 'top'] as $l): ?><button type="button" class="ps-btn" data-look="<?= $l ?>"><?= ucfirst($l) ?></button><?php endforeach ?><button type="button" class="ps-btn" data-frame>Frame all</button></div>
        <?= $check('flat', 'True colors (no lighting)') . $check('wire', 'UV lines in 2D') ?>
        <label class="ps-slider"><span>Resolution</span><select data-res><option value="512">512</option><option value="1024">1024</option><option value="2048">2048</option><option value="4096">4096 (heavy)</option></select></label>
        <ul class="ps-parts" data-parts></ul>
      </section>
    </aside>
  </div>

  <div class="ps-foot"><span data-saved></span><span data-pen></span><span class="ps-hint">Drag on the model to paint · drag empty space to turn it · wheel zooms</span></div>

  <dialog class="ps-dialog" data-export>
    <h2>Export textures</h2>
    <label>What<select name="what"><option value="painted">Painted parts</option><option value="one">Selected part</option><option value="all">All 39 parts</option></select></label>
    <label>Format<select name="format"><option value="png">PNG</option><option value="tga">TGA</option><option value="uv">UV template (PNG)</option></select></label>
    <label>Size<select name="size"><option>128</option><option>256</option><option>512</option><option selected>1024</option><option>2048</option></select></label>
    <label>File names<select name="names"><option value="game">Game style (r_thigh)</option><option value="site">Site style (BP_R_Thigh)</option></select></label>
    <div class="ps-row"><button type="button" class="btn btn-red btn-sm" data-ex-go>Export</button><button type="button" class="btn btn-line btn-sm" data-ex-cancel>Cancel</button></div>
  </dialog>
  <dialog class="ps-dialog" data-help>
    <h2>Paint Studio help</h2>
    <dl>
      <dt>Paint</dt><dd>Drag on the model or the 2D sheet. Shift+click draws a straight line from the last stroke.</dd>
      <dt>Turn / move / zoom</dt><dd>Use the pad in the corner, or: drag empty space, right-drag or Alt+drag to turn. Middle-drag, Space+drag or Shift+right-drag to move. Arrow keys move the camera (Shift+arrows turn), Page Up / Down move faster. Wheel zooms, Shift+wheel moves up and down.</dd>
      <dt>Space controls</dt><dd>Hold Space and drag to move the canvas. Space+Ctrl drags to zoom (right or up zooms in). Space+Shift drags to rotate: the model in 3D, the sheet in 2D. A resets the view.</dd>
      <dt>Straight lines</dt><dd>Press L, click A, then click B. Hold Shift to snap the angle. Works with every brush tool.</dd>
      <dt>Selections</dt><dd>Q selects, W is the magic wand. Shift adds, Alt subtracts. Painting, fills, gradients and adjustments stay inside. Ctrl+A all · Ctrl+D none · Ctrl+I invert · Ctrl+C / X / V · Delete clears.</dd>
      <dt>Stabilizer</dt><dd>Smooth averages your hand. Rope pulls the brush on a string for very clean curves.</dd>
      <dt>Symmetry</dt><dd>Left/right mirrors across the body. Front/back, up/down and radial work around each part. Red rings show where the copies land. In 2D, left/right and up/down flip across the sheet.</dd>
      <dt>Brush size</dt><dd>[ and ], or hold B and drag sideways.</dd>
      <dt>Tools</dt><dd>B brush · E eraser · G fill · I pick · S smudge · U blur · C clone · D lighten · N darken · J shape · K gradient · T transform · H move view · R turn</dd>
      <dt>Hide UI</dt><dd>Z hides everything except the tools, so the model fills the page. Press Z again to bring it back. Panels opens colors and layers on top. For real fullscreen, also press F11.</dd>
      <dt>Quick</dt><dd>Ctrl+click picks a color · X swaps colors · M symmetry · F focus part · A frame all · 1 / 2 / 3 switch views · Ctrl+Z, Ctrl+Y · Ctrl+J duplicate layer · Ctrl+E merge down · Ctrl+S saves the project file</dd>
      <dt>Clone</dt><dd>Alt+click to set the source, then paint.</dd>
      <dt>Tablet</dt><dd>Pressure works with any pen the browser sees. The eraser end erases and the side button turns the model. Once a pen is used, fingers only move the view. If pressure is missing on Windows, turn on Windows Ink in your tablet's settings.</dd>
      <dt>Saving</dt><dd>Your painting is kept in this browser. Use Save for a project file you can back up or move.</dd>
    </dl>
    <button type="button" class="btn btn-red btn-sm" data-help-close>Close</button>
  </dialog>
</div>
