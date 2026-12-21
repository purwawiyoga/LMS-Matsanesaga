<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Hooks
| -------------------------------------------------------------------------
| This file lets you define "hooks" to extend CI without hacking the core
| files.  Please see the user guide for info:
|
|	https://codeigniter.com/user_guide/general/hooks.html
|
*/

$hook['pre_controller'][] = array(
    'class'    => 'Integration_hooks',
    'function' => 'pre_controller',
    'filename' => 'Integration_hooks.php',
    'filepath' => 'hooks'
);

$hook['post_controller_constructor'][] = array(
    'class'    => 'Integration_hooks',
    'function' => 'post_controller_constructor',
    'filename' => 'Integration_hooks.php',
    'filepath' => 'hooks'
);

$hook['post_controller'][] = array(
    'class'    => 'Integration_hooks',
    'function' => 'post_controller',
    'filename' => 'Integration_hooks.php',
    'filepath' => 'hooks'
);

$hook['post_controller'][] = array(
    'class'    => 'Integration_hooks',
    'function' => 'log_queries_guarded',
    'filename' => 'Integration_hooks.php',
    'filepath' => 'hooks'
);
