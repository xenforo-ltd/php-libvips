--TEST--
Vips\Image cannot be constructed, cloned, serialised or given dynamic properties
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
$cases = [
    'new' => fn() => new Image(),
    'clone' => fn() => clone $img,
    'serialize' => fn() => serialize($img),
    'unserialize' => fn() => unserialize('O:10:"Vips\Image":0:{}'),
    'dynamic property' => function () use ($img) { $img->foo = 1; },
    'without constructor' => fn() => (new ReflectionClass(Image::class))->newInstanceWithoutConstructor(),
];
foreach ($cases as $name => $fn) {
    try {
        $fn();
        echo "$name: no error\n";
    } catch (Throwable $e) {
        echo "$name: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}
var_dump((new ReflectionClass(Image::class))->isFinal());
--EXPECT--
new: Error: Call to private Vips\Image::__construct() from global scope
clone: Error: Trying to clone an uncloneable object of class Vips\Image
serialize: Exception: Serialization of 'Vips\Image' is not allowed
unserialize: Exception: Unserialization of 'Vips\Image' is not allowed
dynamic property: Error: Cannot create dynamic property Vips\Image::$foo
without constructor: ReflectionException: Class Vips\Image is an internal class marked as final that cannot be instantiated without invoking its constructor
bool(true)
