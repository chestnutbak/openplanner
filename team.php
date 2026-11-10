<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/bootstrap.php';
if (is_string($_GET['invite'] ?? null) && $_GET['invite'] !== '' && !currentUser()) {
    header('Cache-Control: no-store');
    header('Location: signup?invite=' . rawurlencode($_GET['invite']), true, 302);
    exit;
}
requirePageUser();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>OpenPlanner</title></head>
<body>
<p><a href="schedule.php">Continue to My schedule</a></p>
<script>
(() => {
    const url = new URL(location.href);
    const pages = { my: 'schedule.php', services: 'organization_services.php', planner: 'planner.php', people: 'people.php', teams: 'teams.php', members: 'access.php' };
    const tab = url.searchParams.get('tab');
    const section = url.searchParams.get('section');
    const hash = url.hash.slice(1);
    const pageFor = (key) => Object.hasOwn(pages, key) ? pages[key] : '';
    const destination = tab === 'settings' ? pageFor(section) || pages.people : pageFor(tab) || pageFor(hash) || (/^service-(\d+|new)$/.test(hash) || url.searchParams.has('service') ? pages.services : pages.my);
    url.pathname = url.pathname.replace(/team(?:\.php)?$/, destination);
    url.searchParams.delete('tab'); url.searchParams.delete('section');
    if (!/^service-(\d+|new)$/.test(hash)) url.hash = '';
    location.replace(url.pathname + url.search + url.hash);
})();
</script>
</body></html>
