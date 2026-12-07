<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Генерирует новый буквенный код капчи и сохраняет его в сессии.
 */
function generateLetterCaptcha(string $scope = 'default', int $length = 5, bool $includeDigits = false): string
{
    // Исключаем визуально похожие символы (I, O, 0, 1)
    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $alphabet = $includeDigits ? ($letters . '23456789') : $letters;
    $maxIndex = strlen($alphabet) - 1;

    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $alphabet[random_int(0, $maxIndex)];
    }

    $_SESSION['letter_captcha'][$scope] = [
        'code'       => $code,
        'created_at' => time(),
    ];

    return $code;
}

/**
 * Возвращает текущий код капчи для указанного scope или создаёт новый.
 */
function getLetterCaptchaCode(string $scope = 'default', int $length = 5, bool $includeDigits = false): string
{
    if (
        empty($_SESSION['letter_captcha'][$scope]) ||
        empty($_SESSION['letter_captcha'][$scope]['code'])
    ) {
        return generateLetterCaptcha($scope, $length, $includeDigits);
    }

    return (string)$_SESSION['letter_captcha'][$scope]['code'];
}

/**
 * Проверяет введённый пользователем текст капчи (без учёта регистра).
 */
function verifyLetterCaptcha(string $scope, string $input, bool $refreshAfterCheck = true): bool
{
    $stored = $_SESSION['letter_captcha'][$scope]['code'] ?? null;
    $normalizedInput = strtoupper(trim($input));

    $isValid = is_string($stored) && $stored !== '' && hash_equals(strtoupper($stored), $normalizedInput);

    if ($refreshAfterCheck) {
        generateLetterCaptcha($scope);
    }

    return $isValid;
}

/**
 * Ищет подходящий TTF-шрифт, если он есть в проекте/системе.
 */
function findCaptchaFontPath(): ?string
{
    $candidates = [
        __DIR__ . '/../assets/fonts/font.ttf',
        __DIR__ . '/../assets/fonts/arial.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        'C:/Windows/Fonts/arialbd.ttf',
    ];

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }

    return null;
}

/**
 * Рисует и выводит PNG-изображение капчи с буквами в тёмно-золотом стиле.
 */
function outputLetterCaptchaImage(string $code, int $width = 190, int $height = 56): void
{
    if (!extension_loaded('gd')) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'GD extension is not enabled';
        return;
    }

    $image = imagecreatetruecolor($width, $height);
    imageantialias($image, true);

    // Палитра под тёмный пергамент / арканум PixelQuest
    $bgColor       = imagecolorallocate($image, 24, 18, 30);
    $borderColor   = imagecolorallocate($image, 168, 132, 68);
    $noiseDotLight = imagecolorallocate($image, 195, 158, 86);
    $noiseDotDark  = imagecolorallocate($image, 62, 46, 76);
    $lineColor1    = imagecolorallocatealpha($image, 212, 175, 95, 78);
    $lineColor2    = imagecolorallocatealpha($image, 120, 92, 145, 82);
    $textGold      = imagecolorallocate($image, 242, 206, 122);
    $textParchment = imagecolorallocate($image, 232, 222, 208);
    $shadowColor   = imagecolorallocate($image, 10, 7, 14);

    imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $bgColor);

    // Фоновые точки-пиксели
    for ($i = 0; $i < 220; $i++) {
        $x = random_int(2, $width - 3);
        $y = random_int(2, $height - 3);
        $dotColor = ($i % 2 === 0) ? $noiseDotLight : $noiseDotDark;
        imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, $dotColor);
    }

    // Волнистые / диагональные линии поверх фона
    for ($i = 0; $i < 5; $i++) {
        $x1 = random_int(0, (int)($width * 0.3));
        $y1 = random_int(4, $height - 4);
        $x2 = random_int((int)($width * 0.7), $width);
        $y2 = random_int(4, $height - 4);
        imageline($image, $x1, $y1, $x2, $y2, ($i % 2 === 0) ? $lineColor1 : $lineColor2);
    }

    $fontFile = findCaptchaFontPath();
    $chars = preg_split('//u', $code, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $count = count($chars);

    if ($count > 0) {
        if ($fontFile !== null) {
            $fontSize = 22;
            $slotWidth = ($width - 24) / $count;

            foreach ($chars as $index => $char) {
                $angle = random_int(-18, 18);
                $x = (int)(12 + $index * $slotWidth + random_int(0, 6));
                $y = (int)($height * 0.72 + random_int(-4, 4));
                $color = ($index % 2 === 0) ? $textGold : $textParchment;

                imagettftext($image, $fontSize, $angle, $x + 2, $y + 2, $shadowColor, $fontFile, $char);
                imagettftext($image, $fontSize, $angle, $x, $y, $color, $fontFile, $char);
            }
        } else {
            // Запасной вариант через встроенный GD-шрифт (увеличиваем через масштабирование)
            $gdFont = 5;
            $charW = imagefontwidth($gdFont);
            $charH = imagefontheight($gdFont);
            $padX = 12;
            $padY = 10;

            $tmpW = $count * ($charW + 6) + $padX * 2;
            $tmpH = $charH + $padY * 2;
            $tmpImg = imagecreatetruecolor($tmpW, $tmpH);
            $tmpBg = imagecolorallocatealpha($tmpImg, 0, 0, 0, 127);
            imagealphablending($tmpImg, false);
            imagesavealpha($tmpImg, true);
            imagefilledrectangle($tmpImg, 0, 0, $tmpW, $tmpH, $tmpBg);
            imagealphablending($tmpImg, true);

            $tmpShadow = imagecolorallocate($tmpImg, 10, 7, 14);
            $tmpGold   = imagecolorallocate($tmpImg, 242, 206, 122);
            $tmpCream  = imagecolorallocate($tmpImg, 232, 222, 208);

            foreach ($chars as $index => $char) {
                $cx = $padX + $index * ($charW + 6);
                $cy = $padY + random_int(-3, 3);
                $cColor = ($index % 2 === 0) ? $tmpGold : $tmpCream;

                imagestring($tmpImg, $gdFont, $cx + 1, $cy + 1, $char, $tmpShadow);
                imagestring($tmpImg, $gdFont, $cx, $cy, $char, $cColor);
            }

            imagecopyresampled(
                $image,
                $tmpImg,
                14,
                6,
                0,
                0,
                $width - 28,
                $height - 12,
                $tmpW,
                $tmpH
            );
            imagedestroy($tmpImg);
        }
    }

    // Ещё пара тонких штрихов поверх букв
    for ($i = 0; $i < 2; $i++) {
        imageline(
            $image,
            random_int(10, 40),
            random_int(10, $height - 10),
            random_int($width - 45, $width - 10),
            random_int(10, $height - 10),
            $lineColor1
        );
    }

    imagerectangle($image, 0, 0, $width - 1, $height - 1, $borderColor);

    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    imagepng($image);
    imagedestroy($image);
}