<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/security.php';
require_once __DIR__ . '/lib/header.php';
$config = require __DIR__ . '/config.php';
$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'th';
$page = (string) ($_GET['page'] ?? 'privacy');
$content = [
    'en' => [
        'privacy' => ['Privacy policy', [
            ['Support reports', 'The public support form stores your report, optional reply email and affected local page for site administrators only. Other page query data is discarded. Replies are manual and reports remain until an administrator deletes them. A hashed network address limits submissions; buckets older than one day are pruned on new submissions. Hosting logs may separately contain addresses. Do not send passwords or sensitive personal information.'],
            ['Information we process', 'Public songs can be browsed without an account. Accounts store a username, display name, password hash, language preferences and optional two-factor authentication data. Organizations store membership, people/contact details, availability, service plans and assignments entered by their members. We also store contributions, revision authorship, import sources and optional push subscriptions.'],
            ['Why and who can access it', 'We use this information to provide accounts, library editing, planning, notifications and abuse prevention. Organization data is restricted by membership and role; site administrators manage accounts and organizations. Song contributions and published credits may be public. Do not enter sensitive personal information in public songs, suggestions or credits.'],
            ['Logs and retention', 'Hosting and security systems may record IP addresses, request details and login attempts. Account and organization data remain while needed to operate the service; song revision and import records remain with their songs. Deletion may not immediately remove backups or hosting logs. Specific backup and log retention periods must be confirmed by the operator.'],
            ['Other services', 'Hosting/storage and browser push providers process requests needed to deliver the service. Some pages request fonts from Google. Optional CAPTCHA providers receive browser/security information when enabled. Editor metadata lookup sends title and artist to Apple, not lyrics. AI-assisted imports, when configured and chosen, send source content to Google Gemini. Opening external media or source links sends you to services governed by their own policies.'],
            ['Embedded listening', 'Selecting a YouTube or Spotify listening button loads that provider in an embedded player. The provider receives your network address, browser information and the recording requested, and may use cookies or other storage under its own policies. YouTube uses its privacy-enhanced embed domain. Providers may show advertisements or require sign-in; players are not loaded before you select a listening button. Closing the player stops playback.'],
            ['Your choices and requests', 'You can change account preferences and disable push notifications. Ask the operator about access, correction, export or deletion of your personal information, and any rights available under applicable law. Organization administrators can help with their organization records. Applicable legal bases, international transfers and supervisory-authority details require operator review before this draft is finalized.'],
        ]],
        'terms' => ['Terms of use', [
            ['Using the service', 'This service helps people find worship songs, transpose charts and organize service plans. Keep your account secure and use the service lawfully. Organization owners are responsible for managing access and the personal information they enter.'],
            ['Contributions and permissions', 'Only submit lyrics, charts, audio, files and personal information that you are authorized to provide. By submitting content you authorize its storage, display and processing for the service features you use; you do not transfer ownership of the underlying work. Public library contributions may be viewed and exported by others.'],
            ['Copyright and external services', 'Availability here is not a licence to reproduce, perform, stream, record or redistribute a work. Obtain any permissions required for your use. Follow the terms of linked services; audio previews are not full-track downloads. See the copyright page for reporting concerns.'],
            ['Accuracy and availability', 'Charts, transpositions, credits, suggested keys and automatically found metadata may be incomplete or incorrect. Review them before use. Scheduling and notification delivery are not guaranteed. Keep independent copies of important plans.'],
            ['Misuse and changes', 'Do not abuse accounts, upload malicious material, bypass access controls or disrupt the service. The operator may restrict access or remove content to address misuse or rights concerns. Features and policies may change; material policy changes should be communicated by the operator. These draft terms do not exclude rights that cannot be excluded under applicable law.'],
        ]],
        'storage' => ['Cookies and browser storage', [
            ['Session cookies', 'A session cookie supports sign-in, CSRF protection and anti-abuse checks. Browser authentication expires after four hours of inactivity; installed-app authentication lasts up to 30 days. The wl_app cookie records whether you use the installed app and is set for up to one year.'],
            ['Language preferences and drafts', 'Local storage remembers interface and song-language preferences and your light/dark theme until you clear it. The theme is stored only in this browser. Signed-in language preferences are also saved to your account. Session storage may temporarily hold an unsaved song draft during navigation; the draft is removed when consumed and is normally limited to the browser tab session.'],
            ['Offline cache', 'The service worker caches static assets and songs opened in play mode for offline use. Cached copies may remain on your device after sign-out, until browser site data is cleared or the cache is replaced. On shared devices, clear site data after use.'],
            ['Notifications and third parties', 'Push notifications require your browser permission and can be disabled in the account controls or browser settings. Optional CAPTCHA and linked third-party services may use their own storage. This application does not include advertising or analytics trackers; deployment-specific services must be reviewed separately by the operator.'],
            ['Managing storage', 'Use your browser site settings to inspect or clear cookies, local/session storage, offline caches and notification permissions. Clearing site data can sign you out and remove preferences, unsaved drafts and offline songs. Blocking necessary storage may prevent sign-in or offline features from working.'],
        ]],
        'copyright' => ['Copyright and content concerns', [
            ['Ownership and licensing', 'Songs, lyrics, charts, recordings and artwork belong to their respective rights holders. Credits and source links are provided where known, but their presence does not establish a licence or guarantee accuracy. Users must obtain permissions appropriate to their use.'],
            ['Report a concern', 'Send the operator the exact song/page or file URL, the work involved, the nature of the concern and the action requested. For a copyright report, identify yourself as the rights holder or authorized representative and provide a way to reply plus supporting information. Do not send unnecessary identity documents or sensitive data.'],
            ['Review process', 'The operator will review sufficiently detailed reports, may request clarification, and may restrict or remove disputed content while investigating. Relevant report details may be shared with the contributor where necessary to resolve the issue. No fixed response time is promised by this draft.'],
            ['Corrections and disputes', 'Contributors may provide evidence of permission, attribution corrections or other relevant context. A report or removal is not a final legal determination. This page is a practical reporting process, not a statement of compliance with a particular statutory notice or counter-notice regime.'],
        ]],
    ],
    'th' => [
        'privacy' => ['นโยบายความเป็นส่วนตัว', [
            ['รายงานปัญหา', 'แบบฟอร์มช่วยเหลือสาธารณะเก็บข้อความ อีเมลตอบกลับที่ไม่บังคับ และเส้นทางหน้าในเว็บไซต์สำหรับผู้ดูแลเท่านั้น โดยตัดข้อมูลคำค้นอื่นออก ผู้ดูแลตอบด้วยตนเองและเก็บรายงานจนกว่าจะลบ ระบบใช้ค่าแฮชที่อยู่เครือข่ายจำกัดการส่ง และล้างรายการจำกัดที่เก่ากว่าหนึ่งวันเมื่อมีการส่งใหม่ บันทึกโฮสติ้งอาจเก็บที่อยู่แยกต่างหาก ห้ามส่งรหัสผ่านหรือข้อมูลส่วนบุคคลที่อ่อนไหว'],
            ['ข้อมูลที่ประมวลผล', 'ดูเพลงสาธารณะได้โดยไม่ต้องมีบัญชี บัญชีเก็บชื่อผู้ใช้ ชื่อที่แสดง รหัสผ่านแบบแฮช ภาษาที่เลือก และข้อมูลยืนยันตัวตนสองขั้นตอนหากเปิดใช้ องค์กรเก็บสมาชิก ข้อมูลบุคลากรและการติดต่อ เวลาว่าง แผนการนมัสการและงานที่สมาชิกบันทึก รวมถึงผลงานที่ส่ง ประวัติผู้แก้ไข แหล่งนำเข้า และการสมัครรับการแจ้งเตือน'],
            ['วัตถุประสงค์และการเข้าถึง', 'ใช้ข้อมูลเพื่อให้บริการบัญชี แก้ไขคลังเพลง วางแผน แจ้งเตือน และป้องกันการใช้งานที่ไม่เหมาะสม ข้อมูลองค์กรจำกัดตามสมาชิกและบทบาท ผู้ดูแลเว็บไซต์จัดการบัญชีและองค์กร ผลงานในคลังเพลงและเครดิตที่เผยแพร่อาจเป็นข้อมูลสาธารณะ กรุณาไม่ใส่ข้อมูลส่วนบุคคลที่อ่อนไหวในเพลง ข้อเสนอ หรือเครดิตสาธารณะ'],
            ['บันทึกระบบและการเก็บรักษา', 'ระบบโฮสติ้งและความปลอดภัยอาจบันทึก IP รายละเอียดคำขอและความพยายามเข้าสู่ระบบ ข้อมูลบัญชีและองค์กรเก็บเท่าที่จำเป็นต่อบริการ ประวัติแก้ไขและแหล่งนำเข้าเก็บคู่กับเพลง การลบอาจไม่ลบสำเนาสำรองหรือบันทึกโฮสติ้งทันที ผู้ดำเนินการต้องยืนยันระยะเวลาเก็บบันทึกและสำเนาสำรองก่อนจัดทำนโยบายฉบับสมบูรณ์'],
            ['บริการภายนอก', 'ผู้ให้บริการโฮสติ้ง ที่เก็บไฟล์ และการแจ้งเตือนเบราว์เซอร์ประมวลผลคำขอเพื่อให้บริการ บางหน้าโหลดแบบอักษรจาก Google หากเปิดใช้ CAPTCHA ผู้ให้บริการจะได้รับข้อมูลเบราว์เซอร์และความปลอดภัย การค้นหาข้อมูลเพลงส่งเฉพาะชื่อเพลงและศิลปินให้ Apple ไม่ส่งเนื้อเพลง การนำเข้าด้วย AI เมื่อกำหนดค่าและเลือกใช้จะส่งเนื้อหาต้นทางให้ Google Gemini การเปิดลิงก์สื่อหรือแหล่งที่มาอยู่ภายใต้นโยบายของบริการนั้น'],
            ['ฟังเพลงในแอป', 'เมื่อกดปุ่ม YouTube หรือ Spotify จะโหลดเครื่องเล่นของบริการนั้น ผู้ให้บริการจะได้รับที่อยู่เครือข่าย ข้อมูลเบราว์เซอร์ และเพลงที่ขอ และอาจใช้คุกกี้หรือที่เก็บข้อมูลตามนโยบายของตน YouTube ใช้โดเมนแบบเพิ่มความเป็นส่วนตัว บริการอาจแสดงโฆษณาหรือให้เข้าสู่ระบบ เครื่องเล่นจะไม่โหลดก่อนกดปุ่มฟัง ปิดเครื่องเล่นเพื่อหยุดเล่น'],
            ['ทางเลือกและคำขอ', 'คุณเปลี่ยนการตั้งค่าบัญชีและปิดการแจ้งเตือนได้ ติดต่อผู้ดำเนินการเพื่อสอบถามการเข้าถึง แก้ไข ส่งออก หรือลบข้อมูล และสิทธิตามกฎหมายที่ใช้บังคับ ผู้ดูแลองค์กรช่วยจัดการข้อมูลในองค์กรได้ ฐานกฎหมาย การส่งข้อมูลระหว่างประเทศ และรายละเอียดหน่วยงานกำกับดูแลต้องได้รับการตรวจสอบโดยผู้ดำเนินการก่อนใช้นโยบายฉบับสมบูรณ์'],
        ]],
        'terms' => ['ข้อกำหนดการใช้งาน', [
            ['การใช้บริการ', 'บริการนี้ช่วยค้นหาเพลงนมัสการ เปลี่ยนคีย์ และวางแผนการนมัสการ กรุณารักษาความปลอดภัยบัญชีและใช้งานอย่างถูกกฎหมาย เจ้าขององค์กรรับผิดชอบการจัดการสิทธิ์และข้อมูลส่วนบุคคลที่บันทึก'],
            ['ผลงานและสิทธิ์ที่อนุญาต', 'ส่งเฉพาะเนื้อเพลง คอร์ด เสียง ไฟล์ และข้อมูลส่วนบุคคลที่คุณมีสิทธิ์ส่ง การส่งอนุญาตให้บริการจัดเก็บ แสดง และประมวลผลตามคุณสมบัติที่ใช้ ไม่ได้โอนกรรมสิทธิ์ในผลงาน ผลงานในคลังสาธารณะอาจมีผู้อื่นดูหรือส่งออกได้'],
            ['ลิขสิทธิ์และบริการภายนอก', 'การมีผลงานในเว็บไซต์ไม่ใช่ใบอนุญาตให้ทำซ้ำ แสดง สตรีม บันทึก หรือเผยแพร่ต่อ ผู้ใช้ต้องขออนุญาตตามการใช้งานและปฏิบัติตามข้อกำหนดของบริการที่เชื่อมโยง ตัวอย่างเสียงไม่ใช่การดาวน์โหลดเพลงเต็ม ดูหน้าลิขสิทธิ์เพื่อแจ้งข้อกังวล'],
            ['ความถูกต้องและความพร้อมใช้', 'คอร์ด การเปลี่ยนคีย์ เครดิต คีย์แนะนำ และข้อมูลอัตโนมัติอาจไม่ครบหรือผิดพลาด โปรดตรวจสอบก่อนใช้ ไม่รับประกันการส่งแจ้งเตือนหรือความพร้อมของตาราง ควรเก็บสำเนาแผนสำคัญแยกไว้'],
            ['การใช้งานที่ไม่เหมาะสมและการเปลี่ยนแปลง', 'ห้ามใช้บัญชีในทางที่ผิด อัปโหลดสิ่งอันตราย ข้ามการควบคุมสิทธิ์ หรือรบกวนบริการ ผู้ดำเนินการอาจจำกัดสิทธิ์หรือนำเนื้อหาออกเพื่อจัดการการละเมิดหรือข้อกังวลด้านสิทธิ์ คุณสมบัติและนโยบายอาจเปลี่ยน ผู้ดำเนินการควรแจ้งการเปลี่ยนแปลงนโยบายที่สำคัญ ข้อกำหนดฉบับร่างนี้ไม่ตัดสิทธิ์ที่กฎหมายห้ามยกเว้น'],
        ]],
        'storage' => ['คุกกี้และที่เก็บข้อมูลในเบราว์เซอร์', [
            ['คุกกี้เซสชัน', 'คุกกี้เซสชันใช้เข้าสู่ระบบ ป้องกัน CSRF และการใช้งานที่ไม่เหมาะสม การยืนยันตัวตนในเบราว์เซอร์หมดอายุเมื่อไม่ใช้งานสี่ชั่วโมง ส่วนแอปที่ติดตั้งอยู่ได้นานสูงสุด 30 วัน คุกกี้ wl_app ระบุการใช้งานแอปที่ติดตั้งและมีอายุสูงสุดหนึ่งปี'],
            ['ภาษาและฉบับร่าง', 'Local storage จำภาษาหน้าเว็บ ภาษาเพลง และโหมดสว่างหรือมืดจนกว่าจะล้างข้อมูล โหมดสีเก็บเฉพาะในเบราว์เซอร์นี้ หากเข้าสู่ระบบจะบันทึกภาษาลงบัญชีด้วย Session storage อาจเก็บฉบับร่างเพลงชั่วคราวระหว่างเปลี่ยนหน้าและลบเมื่อเรียกใช้ โดยปกติจำกัดอยู่ในเซสชันของแท็บ'],
            ['แคชออฟไลน์', 'Service worker เก็บไฟล์หน้าตาเว็บและเพลงที่เปิดในโหมดเล่นเพื่อใช้ออฟไลน์ สำเนาอาจยังอยู่หลังออกจากระบบจนกว่าจะล้างข้อมูลเว็บไซต์หรือแทนที่แคช หากใช้เครื่องร่วมกับผู้อื่นควรล้างข้อมูลเว็บไซต์หลังใช้งาน'],
            ['การแจ้งเตือนและบุคคลภายนอก', 'การแจ้งเตือนต้องได้รับอนุญาตจากเบราว์เซอร์และปิดได้ในบัญชีหรือการตั้งค่าเบราว์เซอร์ CAPTCHA และบริการภายนอกอาจใช้ที่เก็บข้อมูลของตน แอปพลิเคชันนี้ไม่มีตัวติดตามโฆษณาหรือสถิติ ผู้ดำเนินการต้องตรวจบริการเพิ่มเติมที่ติดตั้งในระบบจริงแยกต่างหาก'],
            ['จัดการข้อมูล', 'ใช้การตั้งค่าเว็บไซต์ในเบราว์เซอร์เพื่อตรวจหรือล้างคุกกี้ local/session storage แคชออฟไลน์ และสิทธิ์แจ้งเตือน การล้างข้อมูลอาจออกจากระบบและลบการตั้งค่า ฉบับร่าง และเพลงออฟไลน์ การบล็อกที่เก็บข้อมูลที่จำเป็นอาจทำให้เข้าสู่ระบบหรือใช้ออฟไลน์ไม่ได้'],
        ]],
        'copyright' => ['ลิขสิทธิ์และข้อกังวลเกี่ยวกับเนื้อหา', [
            ['เจ้าของผลงานและใบอนุญาต', 'เพลง เนื้อเพลง คอร์ด เสียง และภาพเป็นของผู้ทรงสิทธิ์แต่ละราย เครดิตและแหล่งที่มาแสดงเท่าที่ทราบ แต่ไม่ได้ยืนยันใบอนุญาตหรือรับรองความถูกต้อง ผู้ใช้ต้องขออนุญาตให้เหมาะกับการใช้'],
            ['แจ้งข้อกังวล', 'ส่ง URL ของเพลง หน้า หรือไฟล์ที่ชัดเจน ระบุผลงาน ลักษณะข้อกังวล และการดำเนินการที่ต้องการ สำหรับเรื่องลิขสิทธิ์ให้ระบุว่าคุณเป็นเจ้าของสิทธิ์หรือตัวแทนที่ได้รับอนุญาต พร้อมช่องทางตอบกลับและข้อมูลสนับสนุน ไม่ต้องส่งเอกสารยืนยันตัวตนหรือข้อมูลอ่อนไหวที่ไม่จำเป็น'],
            ['กระบวนการตรวจสอบ', 'ผู้ดำเนินการจะพิจารณารายงานที่มีรายละเอียดเพียงพอ อาจขอข้อมูลเพิ่มและจำกัดหรือนำเนื้อหาออกระหว่างตรวจสอบ อาจแบ่งปันรายละเอียดที่เกี่ยวข้องกับผู้ส่งผลงานเท่าที่จำเป็นเพื่อแก้ปัญหา ฉบับร่างนี้ไม่กำหนดเวลาตอบกลับตายตัว'],
            ['การแก้ไขและข้อพิพาท', 'ผู้ส่งผลงานอาจให้หลักฐานการอนุญาต แก้ไขเครดิต หรืออธิบายบริบท การแจ้งหรือนำออกไม่ใช่คำตัดสินทางกฎหมาย หน้านี้เป็นขั้นตอนรับเรื่องทั่วไป ไม่ใช่การรับรองว่าปฏิบัติตามกระบวนการแจ้งหรือโต้แย้งตามกฎหมายเฉพาะฉบับ'],
        ]],
    ],
];
if (!isset($content[$lang][$page])) {
    http_response_code(404);
    $title = $lang === 'en' ? 'Policy not found' : 'ไม่พบนโยบาย';
    $sections = [];
} else {
    [$title, $sections] = $content[$lang][$page];
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$operator = trim((string) ($config['policies']['operator'] ?? ''));
$email = trim((string) ($config['policies']['contact_email'] ?? ''));
$email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
?>
<!doctype html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= $escape($title) ?> – OpenPlanner</title>
    <link rel="stylesheet" href="assets/header.css">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; color: #3d4459; background: #fff; font: 16px/1.8 system-ui, sans-serif; }
        main { flex: 1; width: 100%; max-width: 860px; padding: 32px 20px 56px; margin: auto; overflow-wrap: anywhere; }
        h1, h2 { color: var(--navy, #252b49); line-height: 1.4; }
        h1 { font-size: 30px; } h2 { font-size: 21px; margin-top: 30px; }
        main a { color: var(--crimson, #a91b30); }
        .policy-nav { display: flex; flex-wrap: wrap; gap: 8px 20px; }
        .policy-nav a { padding: 8px 0; }
        .notice { padding: 16px; border-left: 4px solid var(--crimson, #a91b30); background: #f4f4f6; }
        .contact { border-top: 1px solid #d5d8dc; margin-top: 32px; }
    </style>
</head>
<body>
<?php renderHeader(); ?>
<main>
    <?php foreach (['th', 'en'] as $policyLang):
        [$title, $sections] = $content[$policyLang][$page] ?? [$policyLang === 'en' ? 'Policy not found' : 'ไม่พบนโยบาย', []];
    ?>
    <div data-policy-lang="<?= $policyLang ?>" lang="<?= $policyLang ?>"<?= $policyLang !== $lang ? ' hidden' : '' ?>>
    <h1><?= $escape($title) ?></h1>
    <p class="notice"><?= $policyLang === 'en' ? 'Draft for operator review — not a finalized legal policy. Operator identity, contact details, retention and jurisdiction-specific requirements must be verified before adoption.' : 'ฉบับร่างสำหรับผู้ดำเนินการตรวจสอบ ยังไม่ใช่นโยบายทางกฎหมายฉบับสมบูรณ์ ต้องตรวจสอบชื่อผู้ดำเนินการ ช่องทางติดต่อ ระยะเวลาเก็บข้อมูล และข้อกำหนดตามกฎหมายก่อนประกาศใช้' ?></p>
    <nav class="policy-nav" aria-label="Policies">
        <?php foreach ($content[$policyLang] as $key => [$name]): ?>
        <a href="?page=<?= $key ?>"<?= $key === $page ? ' aria-current="page"' : '' ?>><?= $escape($name) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php foreach ($sections as [$heading, $text]): ?>
    <section><h2><?= $escape($heading) ?></h2><p><?= $escape($text) ?></p></section>
    <?php endforeach; ?>
    <section class="contact">
        <h2><?= $policyLang === 'en' ? 'Operator and contact' : 'ผู้ดำเนินการและช่องทางติดต่อ' ?></h2>
        <p><?= $operator !== '' ? $escape($operator) : ($policyLang === 'en' ? 'Operator details have not yet been published.' : 'ยังไม่ได้เผยแพร่รายละเอียดผู้ดำเนินการ') ?></p>
        <?php if ($email !== ''): ?>
        <p><a href="mailto:<?= $escape($email) ?>"><?= $escape($email) ?></a></p>
        <?php else: ?>
        <p><?= $policyLang === 'en' ? 'A public contact for privacy and copyright requests has not yet been published. This draft must not be treated as an operational request channel.' : 'ยังไม่ได้เผยแพร่ช่องทางติดต่อสาธารณะสำหรับคำขอความเป็นส่วนตัวและลิขสิทธิ์ ฉบับร่างนี้ยังไม่ใช่ช่องทางรับคำขอที่เปิดใช้งาน' ?></p>
        <?php endif; ?>
    </section>
    </div>
    <?php endforeach; ?>
</main>
<?php renderSharedScripts(); ?>
<script src="assets/langs.js"></script>
<script>
    function renderPolicyLanguage() {
        const language = WL.ui === 'th' ? 'th' : 'en';
        for (const panel of document.querySelectorAll('[data-policy-lang]')) {
            panel.hidden = panel.dataset.policyLang !== language;
            if (!panel.hidden) document.title = `${panel.querySelector('h1').textContent} – OpenPlanner`;
        }
        document.documentElement.lang = language;
    }
    WL.mountUiPicker(document.getElementById('uiLangPicker'));
    WL.onChange(renderPolicyLanguage);
    renderPolicyLanguage();
    fetch('auth.php?action=me', { credentials: 'same-origin' })
        .then(async (response) => {
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            WL.init(await response.json());
            renderPolicyLanguage();
        })
        .catch((error) => console.error('Could not load account language preferences:', error));
</script>
</body>
</html>
