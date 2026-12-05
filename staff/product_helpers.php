<?php
/* Helpers shared by the product pages. */

function money_input(string $text, bool $required = true): ?int
{
    $text = trim($text);
    if ($text === '') {
        if ($required) throw new BusinessError('Please enter a price.');
        return null;
    }
    try {
        $v = to_minor($text);
    } catch (InvalidArgumentException $e) {
        throw new BusinessError('Prices must be numbers, for example 8500 or 8500.00.');
    }
    if ($v <= 0) throw new BusinessError('Prices must be more than zero.');
    return $v;
}

/** Store an uploaded product image. Only bitmap formats are accepted, and the file must really be an image. */
function save_image(string $code): ?string
{
    $f = $_FILES['image'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) throw new BusinessError('Images must be under 2 MB.');
    $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !isset($types[$info[2]])) throw new BusinessError('Images must be PNG, JPG or WEBP files.');
    $name = strtolower($code) . '.' . $types[$info[2]];
    move_uploaded_file($f['tmp_name'], APP_DIR . '/assets/img/' . $name);
    return $name;
}
