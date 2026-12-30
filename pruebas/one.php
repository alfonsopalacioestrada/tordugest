<?php namespace Tordugest; $_SERVER['HTTP_HOST']='127.0.0.1:8098'; require '/home/user/wp/wp-load.php'; $GLOBALS['wpdb']->prefix='test_';
try { (new Booking())->confirm((int)$argv[1]); echo 'si'; } catch (NotAvailable $e) { echo 'ocupada'; } catch (\Throwable $e) { echo $e->getMessage(); }
