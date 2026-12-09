<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Markdown (Parsedown) + proširenja:
 *   ::: tip opcija=vrednost …  …  :::    blok (vidi Blocks)
 *   [[Tekst|/adresa]] ili [[Tekst|/adresa|secondary]]   dugme
 *   {{icon ime}}                                        inline SVG ikonica
 *   <!-- … -->                                          komentar, ne prikazuje se
 */
final class Markdown
{
    private \Parsedown $parsedown;
    private Blocks $blocks;
    public const BUTTON_VARIANTS = ['primary', 'secondary', 'outline', 'light'];

    public function __construct(private readonly View $view)
    {
        $this->parsedown = new \Parsedown();
        $this->blocks = new Blocks($view, $this);
    }

    /** Ceo dokument: tekst i blokovi. */
    public function render(string $md, string $file = 'content'): string
    {
        $md = str_replace("\r\n", "\n", $md);
        $md = (string) preg_replace('/<!--.*?-->/s', '', $md);
        $html = '';
        $text = [];
        $block = null; // [tip, opcije, linije, red]
        foreach (explode("\n", $md) as $n => $line) {
            if ($block !== null) {
                if (preg_match('/^:::\s*$/', $line)) {
                    $html .= $this->blocks->render($block[0], $block[1], implode("\n", $block[2]), "$file:{$block[3]}");
                    $block = null;
                } elseif (preg_match('/^:::\s*\S/', $line)) {
                    throw new ContentError("$file:" . ($n + 1) . ': blocks cannot be nested (close the previous block with :::)');
                } else {
                    $block[2][] = $line;
                }
                continue;
            }
            if (preg_match('/^:::\s*([a-z][a-z-]*)\s*(.*)$/', $line, $m)) {
                $html .= $this->prose(implode("\n", $text));
                $text = [];
                $block = [$m[1], $m[2], [], $n + 1];
                continue;
            }
            if (preg_match('/^:::\s*$/', $line)) {
                throw new ContentError("$file:" . ($n + 1) . ': ::: closes a block that was never opened');
            }
            $text[] = $line;
        }
        if ($block !== null) {
            throw new ContentError("$file:{$block[3]}: block `{$block[0]}` is not closed with :::");
        }
        $html .= $this->prose(implode("\n", $text));
        return $html;
    }

    /** Tekst van blokova, u kontejneru za čitanje. */
    private function prose(string $md): string
    {
        $html = $this->text($md);
        return $html === '' ? '' : "<div class=\"container prose\">\n$html</div>\n";
    }

    /** Markdown bez blokova (koristi se i za delove bloka). */
    public function text(string $md): string
    {
        if (trim($md) === '') {
            return '';
        }
        $md = $this->inline($md);
        $html = $this->parsedown->text($md);
        // Pasus koji sadrži samo dugmad dobija klasu za raspored.
        $html = (string) preg_replace('#<p>(\s*<a class="btn )#', '<p class="buttons">$1', $html);
        return $html;
    }

    /** Jedan red (naslov kartice i sl.) bez <p>. */
    public function line(string $md): string
    {
        return $this->parsedown->line($this->inline($md));
    }

    private function inline(string $md): string
    {
        $md = (string) preg_replace_callback(
            '/\[\[([^\]|]+)\|([^\]|]+)(?:\|([a-z]+))?\]\]/',
            function (array $m): string {
                $variant = $m[3] ?? 'primary';
                if ($variant === '') {
                    $variant = 'primary';
                }
                if (!in_array($variant, self::BUTTON_VARIANTS, true)) {
                    throw new ContentError("unknown button variant `$variant` (" . implode(', ', self::BUTTON_VARIANTS) . ')');
                }
                return '<a class="btn btn--' . $variant . '" href="' . $this->view->e(trim($m[2])) . '">' . $this->view->e(trim($m[1])) . '</a>';
            },
            $md
        );
        return (string) preg_replace_callback(
            '/\{\{icon ([a-z0-9-]+)\}\}/',
            fn(array $m): string => $this->view->icon($m[1]),
            $md
        );
    }
}
