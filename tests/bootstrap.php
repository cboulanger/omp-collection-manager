<?php

/**
 * @file tests/bootstrap.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Autoloader for the plugin's unit tests. Only dependency-free classes are
 * tested here; they run without an OMP installation or database.
 */

spl_autoload_register(function (string $class): void {
    $prefix = 'APP\\plugins\\generic\\ompCollectionManager\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
