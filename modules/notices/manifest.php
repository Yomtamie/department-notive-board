<?php
defined('DEPT_BOARD') or exit;
return [
    'label'  => 'Notices',
    'icon'   => '📌',
    'roles'  => ['admin', 'head', 'staff', 'viewer'],
    'schema' => 'schema.sql',
];
