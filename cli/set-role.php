<?php
// Give someone a role, e.g. the first admin once they have signed in:  php cli/set-role.php <username> admin
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
[$name, $role] = [$argv[1] ?? '', $argv[2] ?? ''];
if ($name === '' || !in_array($role, ['user', 'artist', 'mod', 'admin'], true)) exit("usage: php cli/set-role.php <username> user|artist|mod|admin\n");
$st = db()->prepare('UPDATE users SET role = ? WHERE username = ?');
$st->execute([$role, $name]);
if (!$st->rowCount() && !username_taken($name)) exit("No user called $name. They need to sign in once first.\n");
log_action(null, 'set_role_cli', $name, 'role=' . $role);
echo "$name is now $role\n";
