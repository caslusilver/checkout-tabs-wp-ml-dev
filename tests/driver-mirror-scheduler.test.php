<?php
define('ABSPATH', __DIR__ . '/');
$scheduled = []; $next = true; $pending = []; $unscheduled = false;
function as_next_scheduled_action(...$args) { return $GLOBALS['next']; }
function as_has_scheduled_action(...$args) { return (bool) $GLOBALS['next']; }
function as_get_scheduled_actions($query, $format) { if ($query['status'] !== 'pending' || $format !== 'ids') throw new RuntimeException('Expected pending-only query'); return $GLOBALS['pending']; }
function as_schedule_single_action($at, $hook, $args, $group, $unique) { $GLOBALS['scheduled'][] = compact('at','hook','args','group','unique'); }
function as_unschedule_action(...$args) { $GLOBALS['unscheduled'] = true; $GLOBALS['next'] = false; }
require dirname(__DIR__) . '/inc/driver/class-driver-mirror.php';
$method = new ReflectionMethod('CTWPML_Driver_Mirror', 'schedule');
$method->invoke(null, 'ctdrv_mirror_flush', [], time()+10, true);
if (count($scheduled) !== 1 || $scheduled[0]['unique']) throw new RuntimeException('In-progress worker must schedule its continuation without unique suppression');
$pending = [55]; $method->invoke(null, 'ctdrv_mirror_flush', [], time()+10, true);
if (count($scheduled) !== 1) throw new RuntimeException('Pending successor duplicated');
$next = time()+60; $method->invoke(null, 'ctdrv_mirror_flush', [], time()+1, false, true);
if (!$unscheduled || count($scheduled) !== 2 || !$scheduled[1]['unique']) throw new RuntimeException('Committed work must wake an idle future worker');
echo "Action Scheduler: in-progress continuation, pending deduplication and urgent wake passed.\n";
