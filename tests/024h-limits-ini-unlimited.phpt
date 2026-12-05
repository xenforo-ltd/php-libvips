--TEST--
A limit of 0 is unlimited, and the size cap passes input at exactly the limit
--EXTENSIONS--
libvips
--INI--
libvips.max_width=0
libvips.max_input_bytes=170
--FILE--
<?php
$img = Vips\Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'), ['maxWidth' => 20000]);
echo $img->width(), "\n";
--EXPECT--
64
