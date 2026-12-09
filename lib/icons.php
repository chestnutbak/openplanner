<?php
declare(strict_types=1);

function iconSvg(string $name, string $class = '', int $size = 20): string
{
    $name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $class = htmlspecialchars(trim('wl-icon ' . $class), ENT_QUOTES, 'UTF-8');
    return '<svg class="' . $class . '" viewBox="0 0 24 24" width="' . $size . '" height="' . $size
        . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . '<use href="assets/lucide.svg#' . $name . '"></use></svg>';
}
