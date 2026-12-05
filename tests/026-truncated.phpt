--TEST--
A truncated JPEG loads (header only) whatever failOn says
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$data = file_get_contents(__DIR__ . '/images/truncated.jpg');
echo Image::fromString($data)->width(), "\n";
echo Image::fromString($data, ['failOn' => 'truncated'])->width(), "\n";
--EXPECT--
512
512
