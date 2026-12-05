<?php
use Vips\Vips;

/* libvips' memory counters once its worker threads are done. A worker frees its thread's cached
 * pixel buffers (vips_thread_shutdown()) only after it has told the pipeline it is finished, so that
 * can still be going on when the call returns (seen with libvips 8.14, and under valgrind and ASan).
 * The counters must hold still for a few polls; with $until, also until they are back to $until (a
 * real leak never comes back). */
function settled_stats(?array $until = null): array
{
    $last = null;
    $still = 0;
    // Up to 2 s, scaled by VIPS_TEST_TIME_FACTOR for slow (ASan, valgrind) builds.
    $polls = 200 * (float)(getenv('VIPS_TEST_TIME_FACTOR') ?: 1);
    for ($i = 0; $i < $polls; $i++) {
        gc_collect_cycles();
        $now = Vips::memoryStats();
        $still = $last !== null && $now['allocations'] === $last['allocations'] && $now['memory'] === $last['memory']
            ? $still + 1 : 0;
        $back = $until === null
            || ($now['allocations'] === $until['allocations'] && $now['memory'] <= $until['memory'] + 65536);
        if ($still >= 3 && $back) {
            break;
        }
        $last = $now;
        usleep(10000);
    }
    return $now;
}

/* The number of open descriptors, or -1 where /dev/fd cannot be listed. */
function open_fds(): int
{
    $fds = @scandir('/dev/fd');
    return $fds === false ? -1 : count($fds);
}
