--TEST--
Image::writeToFile() propagates an exception from wrapper lookup before producing output
--EXTENSIONS--
libvips
--FILE--
<?php
$image = Vips\Image::blank(3, 2);
$failure = new RuntimeException('unknown wrapper');
set_error_handler(static function () use ($failure) {
    throw $failure;
});
try {
    $image->writeToFile('vips-missing-wrapper://image', Vips\Format::Png);
} catch (Throwable $e) {
    var_dump($e === $failure);
    echo $e->getMessage(), "\n";
} finally {
    restore_error_handler();
}
?>
--EXPECT--
bool(true)
unknown wrapper
