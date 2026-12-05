<?php $forum = (string)config('toribash.forum_url', 'https://forum.toribash.com'); ?>
<article class="doc">
  <h1 class="display page-title">Privacy</h1>
  <p>Toribash Texture is part of Toribash and uses your Toribash account. This page covers what the texture site itself keeps.</p>
  <h2>What we store</h2>
  <ul>
    <li><strong>Account:</strong> your Toribash user ID and name. You sign in on the Toribash forum, which only tells this site your user ID, name and whether the account is banned. This site never sees your password.</li>
    <li><strong>Profile:</strong> the picture, text and links you add yourself. These are public.</li>
    <li><strong>Activity:</strong> your uploads, favorites, collections and reports.</li>
    <li><strong>Security log:</strong> sign-ins, uploads and staff actions, with the IP address, so staff can deal with abuse.</li>
  </ul>
  <p>Accounts from the old Toribash Texture site were moved here with their username, uploads, favorites and collections. Their email addresses and passwords were deleted.</p>
  <h2>Cookies</h2>
  <p>Signing in uses your Toribash forum login. This site adds one cookie to keep your session and one to remember light or dark mode. Preview and paint settings are kept in your own browser. There is no tracking or advertising network.</p>
  <?php if (array_filter((array)config('discord', []))): ?>
  <h2>Staff tools</h2>
  <p>New uploads and reports can be posted to the staff Discord, with the texture’s title, artist and the uploader’s name.</p>
  <?php endif ?>
  <h2>Your choices</h2>
  <p>You can change your profile or delete your account under <a href="/settings">Settings</a>. Deleting removes your profile, favorites and collections, and your uploads too if you choose that. For a copy of your data or other questions, contact the Toribash staff on the <a href="<?= e($forum) ?>" rel="noopener">forum</a>.</p>
</article>
