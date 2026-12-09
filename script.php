<?php
// Имя итогового текстового файла
$outputFile = 'project_code.txt';

// Очищаем файл, если он уже существовал
file_put_contents($outputFile, '');

$rootPath = realpath(__DIR__);

// Создаем итератор для обхода всех файлов
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootPath, RecursiveDirectoryIterator::SKIP_DOTS)
);

// Разрешенные расширения файлов для сохранения
$allowedExtensions = ['php', 'html', 'css', 'js', 'json', 'sql'];
$filesCount = 0;

foreach ($files as $file) {
    $filePath = $file->getRealPath();
    $relativePath = substr($filePath, strlen($rootPath) + 1);

    // Игнорируем папку .git, сам скрипт и итоговый текстовый файл
    if (
        strpos($relativePath, '.git') === 0 || 
        $relativePath === basename(__FILE__) || 
        $relativePath === $outputFile ||
        strpos($relativePath, 'vendor/') === 0 // Пропускаем vendor, если есть сторонние библиотеки
    ) {
        continue;
    }

    // Проверяем, что это файл и у него разрешенное текстовое расширение
    if ($file->isFile() && in_array($file->getExtension(), $allowedExtensions)) {
        // Создаем красивый заголовок-разделитель для файла
        $header = PHP_EOL . str_repeat('=', 80) . PHP_EOL;
        $header .= "ФАЙЛ: " . $relativePath . PHP_EOL;
        $header .= str_repeat('=', 80) . PHP_EOL . PHP_EOL;

        // Читаем содержимое файла
        $content = file_get_contents($filePath);

        // Дописываем заголовок и код в итоговый текстовый файл
        file_put_contents($outputFile, $header . $content, FILE_APPEND);
        $filesCount++;
    }
}

echo "Успешно! Код из {$filesCount} файлов объединен в файл: {$outputFile}" . PHP_EOL;

