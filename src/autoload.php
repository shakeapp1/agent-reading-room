<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'ReadingRoom\\')) {
        $name = str_replace('\\', '/', substr($class, 12));
        foreach ([__DIR__, dirname(__DIR__) . '/wordpress', dirname(__DIR__) . '/standalone'] as $dir) {
            if (is_file("$dir/$name.php")) {
                require "$dir/$name.php";
                return;
            }
        }
    }
});
