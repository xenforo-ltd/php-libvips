--TEST--
macOS: a failed replacement removes its temporary file even when an ACL entry denies deleting it
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (PHP_OS_FAMILY !== 'Darwin') {
    die('skip macOS ACLs only: Linux ACLs cannot deny deleting a file');
}
if (!function_exists('exec')) {
    die('skip exec() is not available');
}
require __DIR__ . '/acl.inc';
$reason = vips_test_acl_unavailable_reason(sys_get_temp_dir());
if ($reason !== null) {
    die((getenv('VIPS_TEST_REQUIRE_ACL') === '1' ? 'fail' : 'skip') . " $reason");
}
?>
--FILE--
<?php
require __DIR__ . '/acl.inc';

$base = sys_get_temp_dir() . '/vips-046h-' . bin2hex(random_bytes(8));
mkdir($base, 0700);
register_shutdown_function(function () use ($base) {
    exec('chmod -R -N ' . escapeshellarg($base) . ' 2>&1; rm -rf ' . escapeshellarg($base));
});
exec('id -un', $out);
$me = $out[0];
$image = \Vips\Image::blank(3, 2);

// Each case denies deleting the target, or every new file in the directory. renameat() needs that
// permission, so the write fails; the temporary file, which has the same entry, must still go.
$cases = [
    'target denies its owner delete' => ['target' => "user:$me deny delete"],
    'target denies everyone delete' => ['target' => 'everyone deny delete'],
    'directory passes deny delete on, existing target' => ['dir' => "user:$me deny delete,file_inherit"],
    'directory passes deny delete on, new file' => ['dir' => "user:$me deny delete,file_inherit", 'new' => true],
    // The hold descriptor is opened before the inherited entries apply, so denying read as well does
    // not stop the cleanup.
    'directory passes deny read and delete on, new file' => ['dir' => "user:$me deny read,delete,file_inherit,only_inherit", 'new' => true],
    // Denying delete_child on the directory also forbids removing the temporary file: the exception
    // names it.
    'directory denies delete_child, existing target' => ['dir' => "user:$me deny delete_child"],
    'directory denies delete_child, new file' => ['dir' => "user:$me deny delete_child", 'new' => true],
];
$n = 0;
foreach ($cases as $label => $case) {
    $dir = "$base/" . $n++;
    mkdir($dir, 0700);
    if (isset($case['dir'])) {
        exec('chmod +a ' . escapeshellarg($case['dir']) . ' ' . escapeshellarg($dir), $o, $status);
        if ($status !== 0) {
            throw new RuntimeException("cannot set an ACL on $dir");
        }
    }
    $target = "$dir/t.png";
    if (empty($case['new'])) {
        file_put_contents($target, 'original');
        if (isset($case['target'])) {
            exec('chmod +a ' . escapeshellarg($case['target']) . ' ' . escapeshellarg($target), $o, $status);
            if ($status !== 0) {
                throw new RuntimeException("cannot set an ACL on $target");
            }
        }
    }
    try {
        $image->writeToFile($target, \Vips\Format::Png);
        $result = 'written';
    } catch (\Vips\Exception $e) {
        $result = get_class($e) . ': ' . preg_replace('/\.vips-[0-9a-f]{24}\.tmp/', '.vips-HEX.tmp',
            str_replace($dir, 'DIR', $e->getMessage()));
    }
    clearstatcache();
    echo "$label\n  $result\n  target: ", var_export(@file_get_contents($target), true),
        "\n  directory: ", preg_replace('/\.vips-[0-9a-f]{24}\.tmp/', '.vips-HEX.tmp',
            implode(' ', array_diff(scandir($dir), ['.', '..'])) ?: '(empty)'), "\n";
    // On macOS, with the hold descriptor open, a temporary file that cannot be removed is left with
    // mode 0 and no ACL: nobody can read it.
    foreach (glob("$dir/.vips-*.tmp") as $left) {
        printf("  left behind: %04o, %s\n", fileperms($left) & 0777, implode(', ', vips_test_acl_entries($left)) ?: 'no ACL');
    }
}
?>
--EXPECT--
target denies its owner delete
  Vips\Exception: Unable to write 'DIR/t.png': Permission denied
  target: 'original'
  directory: t.png
target denies everyone delete
  Vips\Exception: Unable to write 'DIR/t.png': Permission denied
  target: 'original'
  directory: t.png
directory passes deny delete on, existing target
  Vips\Exception: Unable to write 'DIR/t.png': Permission denied
  target: 'original'
  directory: t.png
directory passes deny delete on, new file
  Vips\Exception: Unable to write 'DIR/t.png': Permission denied
  target: false
  directory: (empty)
directory passes deny read and delete on, new file
  Vips\Exception: Unable to write 'DIR/t.png': Permission denied
  target: false
  directory: (empty)
directory denies delete_child, existing target
  Vips\Exception: Unable to write 'DIR/t.png': Permission denied (and its temporary file .vips-HEX.tmp could not be removed: Permission denied)
  target: 'original'
  directory: .vips-HEX.tmp t.png
  left behind: 0000, no ACL
directory denies delete_child, new file
  Vips\Exception: Unable to write 'DIR/t.png': its temporary file .vips-HEX.tmp could not be removed: Permission denied
  target: false
  directory: .vips-HEX.tmp
  left behind: 0000, no ACL
