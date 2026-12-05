--TEST--
memoryStats() returns ints
--EXTENSIONS--
libvips
--FILE--
<?php
$s = Vips\Vips::memoryStats();
var_dump(array_keys($s));
foreach ($s as $v) { if (!is_int($v)) echo "not int\n"; }
--EXPECT--
array(4) {
  [0]=>
  string(6) "memory"
  [1]=>
  string(15) "memoryHighwater"
  [2]=>
  string(11) "allocations"
  [3]=>
  string(5) "files"
}
