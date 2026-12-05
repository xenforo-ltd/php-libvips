--TEST--
Colour arguments: names, hex strings and integer lists, read back through blank()->pixelAt()
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$valid = ['white', 'black', 'transparent', '#f00', '#F00', '#00ff00', '#00FF00', '#0000ff80', '#abc',
    [1, 2, 3], [1, 2, 3, 4], [0, 0, 0, 0], [255, 255, 255, 255]];
foreach ($valid as $c) {
    $label = is_array($c) ? '[' . implode(',', $c) . ']' : $c;
    echo str_pad($label, 14), implode(',', Image::blank(1, 1, $c)->pixelAt(0, 0)), "\n";
}

$invalid = ['#12', '#12345', '#1234567', '#ggg', '', 'blue-ish', 'White', '#', [1, 2], [], [1, 2, 3, 4, 5],
    [256, 0, 0], [-1, 0, 0], [0, 0, 0, 256], ['a', 0, 0], [1.5, 0, 0], [1, 2, null], [1 => 1, 2 => 2, 3 => 3],
    ['r' => 1, 'g' => 2, 'b' => 3]];
foreach ($invalid as $c) {
    $label = is_array($c) ? json_encode($c) : "'$c'";
    try {
        Image::blank(1, 1, $c);
        echo "$label: accepted\n";
    } catch (Throwable $e) {
        echo str_pad($label, 26), get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
white         255,255,255,255
black         0,0,0,255
transparent   0,0,0,0
#f00          255,0,0,255
#F00          255,0,0,255
#00ff00       0,255,0,255
#00FF00       0,255,0,255
#0000ff80     0,0,255,128
#abc          170,187,204,255
[1,2,3]       1,2,3,255
[1,2,3,4]     1,2,3,4
[0,0,0,0]     0,0,0,0
[255,255,255,255]255,255,255,255
'#12'                     ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
'#12345'                  ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
'#1234567'                ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
'#ggg'                    ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
''                        ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
'blue-ish'                ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
'White'                   ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
'#'                       ValueError: Vips\Image::blank(): Argument #3 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
[1,2]                     ValueError: Vips\Image::blank(): Argument #3 ($background) must have 3 or 4 elements, 2 given
[]                        ValueError: Vips\Image::blank(): Argument #3 ($background) must have 3 or 4 elements, 0 given
[1,2,3,4,5]               ValueError: Vips\Image::blank(): Argument #3 ($background) must have 3 or 4 elements, 5 given
[256,0,0]                 ValueError: Vips\Image::blank(): Argument #3 ($background) must contain integers between 0 and 255, 256 given at index 0
[-1,0,0]                  ValueError: Vips\Image::blank(): Argument #3 ($background) must contain integers between 0 and 255, -1 given at index 0
[0,0,0,256]               ValueError: Vips\Image::blank(): Argument #3 ($background) must contain integers between 0 and 255, 256 given at index 3
["a",0,0]                 TypeError: Vips\Image::blank(): Argument #3 ($background) must contain only integers, string given at index 0
[1.5,0,0]                 TypeError: Vips\Image::blank(): Argument #3 ($background) must contain only integers, float given at index 0
[1,2,null]                TypeError: Vips\Image::blank(): Argument #3 ($background) must contain only integers, null given at index 2
{"1":1,"2":2,"3":3}       ValueError: Vips\Image::blank(): Argument #3 ($background) must be a list
{"r":1,"g":2,"b":3}       ValueError: Vips\Image::blank(): Argument #3 ($background) must be a list
