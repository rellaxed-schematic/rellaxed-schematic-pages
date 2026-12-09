<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/** Greška u sadržaju ili podešavanjima (nepoznato polje, loš blok, dupla adresa…). */
final class ContentError extends \RuntimeException
{
}
