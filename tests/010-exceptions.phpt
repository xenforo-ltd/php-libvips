--TEST--
Exception classes exist with the right hierarchy
--EXTENSIONS--
libvips
--FILE--
<?php
var_dump(is_subclass_of(Vips\Exception::class, RuntimeException::class));
var_dump((new ReflectionClass(Vips\Exception::class))->isFinal());
foreach (['UnsupportedFormat', 'LimitExceeded', 'Decode', 'Encode', 'Timeout'] as $n) {
    $c = "Vips\\{$n}Exception";
    $r = new ReflectionClass($c);
    echo $n, ': ', $r->getParentClass()->getName(), ' ', var_export($r->isFinal(), true), "\n";
}
--EXPECT--
bool(true)
bool(false)
UnsupportedFormat: Vips\Exception true
LimitExceeded: Vips\Exception true
Decode: Vips\Exception true
Encode: Vips\Exception true
Timeout: Vips\Exception true
