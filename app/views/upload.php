<?php if (empty($open)): ?><p class="notice">Uploads are closed right now. Please try again later.</p><?php return; endif ?>
<div class="page-head">
  <div>
    <h1 class="display page-title">Upload a texture</h1>
    <p class="page-sub">Drop your files — parts are picked automatically from the file names. Originals are never downloadable.</p>
  </div>
</div>

<div class="up" data-uploader data-max-file="<?= (int)$limits['file'] ?>" data-username="<?= e($u['username']) ?>">
  <section class="up-preview" aria-label="Live 3D preview">
    <div class="viewer" data-up-viewer>
      <div class="viewer-status" data-status>Loading 3D preview…</div>
      <div class="viewer-modes" role="group" aria-label="Display mode">
        <button type="button" data-mode="textured" aria-pressed="true">Textured</button>
        <button type="button" data-mode="colors" aria-pressed="false">Colors only</button>
        <button type="button" data-mode="wireframe" aria-pressed="false">Wireframe</button>
      </div>
      <div class="viewer-panel" id="colour-panel" data-colour-panel hidden>
        <h3>Preview <button type="button" data-reset>Reset</button></h3>
        <label class="slider" data-ch="s"><span>Saturation</span><input type="range" name="s" min="0" max="150" step="1"><output>82%</output></label>
        <label class="slider" data-ch="r"><span>Red</span><input type="range" name="r" min="0" max="150" step="1"><output>100%</output></label>
        <label class="slider" data-ch="g"><span>Green</span><input type="range" name="g" min="0" max="150" step="1"><output>100%</output></label>
        <label class="slider" data-ch="b"><span>Blue</span><input type="range" name="b" min="0" max="150" step="1"><output>100%</output></label>
        <p class="panel-note">Personal viewing settings — they don't change your upload.</p>
      </div>
      <div class="viewer-bar">
        <span class="viewer-hint">Drag to orbit · scroll to zoom</span>
        <span class="viewer-tools">
          <button type="button" class="icon-btn" data-act="adjust" aria-label="Preview settings" aria-expanded="false" aria-controls="colour-panel"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg></button>
          <button type="button" class="icon-btn" data-act="spin" aria-label="Toggle auto-rotate" aria-pressed="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/></svg></button>
          <button type="button" class="icon-btn" data-act="reset" aria-label="Reset camera"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg></button>
          <button type="button" class="icon-btn" data-act="shot" aria-label="Save screenshot" title="Save a transparent picture of the model"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8h4l2-3h4l2 3h4v11H4z"/><circle cx="12" cy="13" r="3.500"/></svg></button>
          <button type="button" class="icon-btn" data-act="shot-copy" aria-label="Copy screenshot" title="Copy a transparent picture of the model"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="8" y="8" width="12" height="12"/><path d="M16 8V4H4v12h4"/></svg></button>
          <button type="button" class="icon-btn" data-act="full" aria-label="Fullscreen"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
        </span>
      </div>
    </div>
    <div class="pose-bar" data-pose-bar role="group" aria-label="Pose"></div>
    <p class="up-coverage" data-coverage>No textures yet — the tori shows your body and joint colours.</p>
  </section>

  <form class="up-form" data-up-form novalidate>
    <fieldset class="up-step">
      <legend><span class="step-n">1</span> Texture files</legend>
      <label class="drop" data-drop>
        <input type="file" data-files multiple accept=".png,.jpg,.jpeg,.webp,.tga,image/png,image/jpeg,image/webp">
        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 16V4M6 10l6-6 6 6M4 20h16"/></svg>
        <strong>Drop texture files here</strong>
        <span>or click to choose · PNG, JPG, WEBP or TGA · up to <?= (int)round($limits['file'] / 1048576) ?> MB each</span>
      </label>
      <div class="up-or">
        <label class="btn btn-line btn-sm">Choose a whole folder<input type="file" data-folder webkitdirectory hidden></label>
        <button type="button" class="btn btn-line btn-sm" data-clear hidden>Remove all</button>
      </div>
      <p class="up-summary" data-summary aria-live="polite"></p>
      <ul class="up-files" data-list></ul>
    </fieldset>

    <fieldset class="up-step">
      <legend><span class="step-n">2</span> Details</legend>
      <div class="form">
        <label>Title<input name="title" maxlength="100" required placeholder="e.g. Neon Samurai"></label>
        <label>Artist<input name="artist" maxlength="100" required value="<?= e($u['username']) ?>"></label>
        <label>Tags <span class="muted small">optional · comma separated</span><input name="tags" maxlength="200" placeholder="anime, dark, realistic"></label>
        <p class="up-type">Type: <strong data-kind>—</strong> <span class="muted small">(detected from the parts)</span></p>
      </div>
    </fieldset>

    <fieldset class="up-step">
      <legend><span class="step-n">3</span> Colors</legend>
      <p class="muted small">Used for parts without a texture, like the game's body and joint colors.</p>
      <div class="up-colors">
        <label class="colour"><span>Body</span><input type="color" name="body_color" value="#ffffff"><input type="text" data-hex="body_color" value="#ffffff" maxlength="7" aria-label="Body colour hex"></label>
        <label class="colour"><span>Joints</span><input type="color" name="joint_color" value="#ffffff"><input type="text" data-hex="joint_color" value="#ffffff" maxlength="7" aria-label="Joint colour hex"></label>
      </div>
    </fieldset>

    <fieldset class="up-step">
      <legend><span class="step-n">4</span> Preview background</legend>
      <p class="muted small">Visitors see your texture on this background (they can still switch for themselves).</p>
      <div class="bg-picker" data-bg-picker role="radiogroup" aria-label="Preview background"></div>
    </fieldset>

    <div class="up-submit">
      <label class="check"><input type="checkbox" name="own" required> I made this texture or have the artist's permission to upload it.</label>
      <p class="alert" data-error role="alert" hidden></p>
      <div class="progress" data-progress hidden><span></span></div>
      <button class="btn btn-red btn-lg" type="submit" data-submit disabled>Upload texture</button>
      <p class="muted small">New uploads are checked by a moderator before they appear in the gallery.</p>
    </div>
  </form>
</div>
