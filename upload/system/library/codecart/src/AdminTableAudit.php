<?php
declare(strict_types=1);

namespace CodeCart\Core;

/**
 * Conservative structural audit of simple list tables, including OCMOD output.
 * No rendering, database access, HTML mutation, or guessing of dynamic columns.
 */
final class AdminTableAudit
{
    /** @return array{tables:int,checked:int,deferred:int,issues:array} */
    public static function inspect(string $source): array
    {
        $summary = ['tables'=>0, 'checked'=>0, 'deferred'=>0, 'issues'=>[]];
        // Preserve offsets for line reporting while ignoring scripts, styles and comments.
        $source = preg_replace_callback(
            '~<(script|style)\b[^>]*>.*?</\1\s*>|<!--.*?-->|\{#.*?#\}~is',
            static fn(array $m): string => preg_replace('/[^\r\n]/', ' ', $m[0]),
            $source
        ) ?? $source;
        $pattern = '~\{%.*?%\}|\{\{.*?\}\}|</?(?:table|thead|tbody|tfoot|tr|td|th)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~is';
        preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE);
        $stack = [];
        foreach ($matches[0] as [$token, $offset]) {
            if (str_starts_with($token, '{')) {
                // Template control flow at cell level can change the number of cells.
                if (str_starts_with($token, '{%') && $stack) {
                    $i = count($stack) - 1;
                    if ($stack[$i]['row'] !== null && !$stack[$i]['cell']) {
                        $stack[$i]['row']['dynamic'] = true;
                    }
                }
                continue;
            }
            if (!preg_match('~^<(/?)(table|thead|tbody|tfoot|tr|td|th)\b~i', $token, $tag)) {
                continue;
            }
            $closing = $tag[1] === '/';
            $name = strtolower($tag[2]);
            if ($name === 'table') {
                if (!$closing) {
                    $summary['tables']++;
                    $stack[] = ['line'=>substr_count($source, "\n", 0, $offset)+1,
                        'section'=>'', 'rows'=>[], 'row'=>null, 'cell'=>false, 'complex'=>false];
                } elseif ($stack) {
                    $table = array_pop($stack);
                    self::finish($table, $summary);
                }
                continue;
            }
            if (!$stack) { continue; }
            $i = count($stack)-1;
            $t = &$stack[$i];
            if (in_array($name, ['thead','tbody','tfoot'], true)) {
                $t['section'] = $closing ? '' : $name;
            } elseif ($name === 'tr') {
                if (!$closing) {
                    if ($t['row'] !== null) { $t['complex'] = true; }
                    $t['row'] = ['section'=>$t['section'], 'line'=>substr_count($source, "\n", 0, $offset)+1,
                        'width'=>0, 'dynamic'=>false, 'cells'=>0];
                    $t['cell'] = false;
                } elseif ($t['row'] !== null) {
                    $t['rows'][] = $t['row'];
                    $t['row'] = null;
                    $t['cell'] = false;
                }
            } elseif ($t['row'] !== null) {
                if ($closing) {
                    $t['cell'] = false;
                } else {
                    if ($t['cell']) { $t['complex'] = true; }
                    $t['cell'] = true;
                    $t['row']['cells']++;
                    if (preg_match('~\browspan\s*=~i', $token)) { $t['complex'] = true; }
                    $width = 1;
                    if (preg_match('~\bcolspan\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $token, $m)) {
                        $value = $m[1] !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));
                        if (!ctype_digit($value) || (int)$value < 1 || (int)$value > 1000) {
                            $t['row']['dynamic'] = true;
                        } else { $width = (int)$value; }
                    }
                    $t['row']['width'] += $width;
                }
            }
            unset($t);
        }
        // Unclosed tables need full Twig/HTML review, not a fabricated width.
        $summary['deferred'] += count($stack);
        return $summary;
    }

    private static function finish(array $table, array &$summary): void
    {
        $headers = array_values(array_filter($table['rows'], static fn($r) => $r['section'] === 'thead'));
        $body = array_values(array_filter($table['rows'], static fn($r) => $r['section'] === 'tbody'));
        if ($table['complex'] || count($headers) !== 1 || $headers[0]['dynamic'] || !$headers[0]['width'] || !$body) {
            $summary['deferred']++;
            return;
        }
        // A conditional row with an ordinary fixed cell count is checked normally;
        // conditional cells and rowspans need real rendered fixtures.
        $checked = false;
        $dynamic = false;
        foreach ($body as $row) {
            if ($row['dynamic']) { $dynamic = true; continue; }
            $checked = true;
            if ($row['width'] !== $headers[0]['width']) {
                $summary['issues'][] = ['table_line'=>$table['line'], 'row_line'=>$row['line'],
                    'expected'=>$headers[0]['width'], 'actual'=>$row['width']];
            }
        }
        if ($checked) { $summary['checked']++; }
        if ($dynamic || !$checked) { $summary['deferred']++; }
    }

    /** Return newly introduced width mismatch signatures; line offsets can change after insertion. */
    public static function introduced(string $before, string $after): array
    {
        $prior = [];
        foreach (self::inspect($before)['issues'] as $issue) {
            $key = $issue['expected'].':'.$issue['actual'];
            $prior[$key] = ($prior[$key] ?? 0) + 1;
        }
        $new = [];
        foreach (self::inspect($after)['issues'] as $issue) {
            $key = $issue['expected'].':'.$issue['actual'];
            if (($prior[$key] ?? 0) > 0) { $prior[$key]--; continue; }
            $new[] = $issue;
        }
        return $new;
    }
}
