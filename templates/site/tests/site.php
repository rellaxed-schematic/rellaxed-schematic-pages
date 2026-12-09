<?php
declare(strict_types=1);

// Testovi samog sajta. Učitava ih engine/tools/test.php na kraju (ne pokreću se sami).
// Dostupno: $real (Core\App nad pravim sajtom, bez nacrta, base_url https://example.test), check(), throws().

if (!function_exists('check')) {
    exit("pokrenuti preko: php engine/tools/test.php\n");
}

check('sajt: naslovna ima tačno jedan H1', substr_count($real->respond('GET', '/')->body, '<h1') === 1);
