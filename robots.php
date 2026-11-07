<?php
declare(strict_types=1);

// The planner is for signed-in members only; never invite crawlers in.
header('Content-Type: text/plain; charset=utf-8');
echo "User-agent: *\nDisallow: /\n";
