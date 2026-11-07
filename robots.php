<?php
declare(strict_types=1);

require __DIR__ . '/lib/seo.php';

header('Content-Type: text/plain; charset=utf-8');
if (!seoIndexable()) {
    echo "User-agent: *\nDisallow: /\n";
} else {
    echo "User-agent: *\nAllow: /\n";
}
