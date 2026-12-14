<?php
$sourceDir = __DIR__; // Папка с проектом (можно указать свой путь)
$outputFile = __DIR__ . '/php_code_dump.txt';
$excludeDirs = ['vendor', 'node_modules', '.git', 'cache'];

$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
        function ($current) use ($excludeDirs, $outputFile) {
            if ($current->getPathname() === $outputFile) {
                return false;
            }
            if ($current->isDir() && in_array($current->getFilename(), $excludeDirs, true)) {
                return false;
            }
            return true;
        }
    )
);

$out = fopen($outputFile, 'wb');
if (!$out) {
    exit("Не удалось создать файл дампа.\n");
}

$count = 0;
foreach ($iterator as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $relativePath = ltrim(str_replace($sourceDir, '', $file->getPathname()), '/\\');
        $header = "========================================\n"
                . "FILE: {$relativePath}\n"
                . "========================================\n\n";
        fwrite($out, $header);
        fwrite($out, file_get_contents($file->getPathname()));
        fwrite($out, "\n\n");
        $count++;
    }
}

fclose($out);
echo "Готово! Собрано файлов: {$count}\nСохранено в: {$outputFile}\n";
