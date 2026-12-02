<?php
function extractInlineScripts(string $html): array
{
    $scripts = [];
    if (preg_match_all('/<script\b([^>]*)>(.*?)<\/script>/is', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $set) {
            if (stripos($set[1], 'src=') !== false) {
                continue;
            }
            $scripts[] = $set[2];
        }
    }
    return $scripts;
}

function checkJsSyntax(string $js, string $label): array
{
    $errors = [];
    $stack = [];
    $pairs = ['}' => '{', ')' => '(', ']' => '['];
    $line = 1;
    $len = strlen($js);
    $i = 0;
    $prevSignificant = '';
    $lastLineOfPrev = 0;

    $regexAllowedAfter = '(,=:[!&|?{};+-*%~^<>';
    $regexKeywords = ['return', 'typeof', 'case', 'in', 'of', 'new', 'delete', 'do', 'else', 'void', 'instanceof', 'throw', 'yield', 'await'];

    while ($i < $len) {
        $c = $js[$i];
        $next = $i + 1 < $len ? $js[$i + 1] : '';

        if ($c === "\n") { $line++; $i++; continue; }
        if ($c === ' ' || $c === "\t" || $c === "\r") { $i++; continue; }

        if ($c === '/' && $next === '/') {
            while ($i < $len && $js[$i] !== "\n") { $i++; }
            continue;
        }

        if ($c === '/' && $next === '*') {
            $i += 2;
            while ($i < $len && !($js[$i] === '*' && $i + 1 < $len && $js[$i + 1] === '/')) {
                if ($js[$i] === "\n") { $line++; }
                $i++;
            }
            $i += 2;
            continue;
        }

        if ($c === "'") {
            $i++;
            $closed = false;
            while ($i < $len) {
                if ($js[$i] === '\\') { $i += 2; continue; }
                if ($js[$i] === "'") { $i++; $closed = true; break; }
                if ($js[$i] === "\n") { $line++; }
                $i++;
            }
            if (!$closed) { $errors[] = "$label: unterminated single-quoted string starting near line $line"; }
            $prevSignificant = "'"; $lastLineOfPrev = $line;
            continue;
        }

        if ($c === '"') {
            $i++;
            $closed = false;
            while ($i < $len) {
                if ($js[$i] === '\\') { $i += 2; continue; }
                if ($js[$i] === '"') { $i++; $closed = true; break; }
                if ($js[$i] === "\n") { $line++; }
                $i++;
            }
            if (!$closed) { $errors[] = "$label: unterminated double-quoted string near line $line"; }
            $prevSignificant = '"'; $lastLineOfPrev = $line;
            continue;
        }

        if ($c === '`') {
            $i++;
            $closed = false;
            while ($i < $len) {
                if ($js[$i] === '\\') { $i += 2; continue; }
                if ($js[$i] === '`') { $i++; $closed = true; break; }
                if ($js[$i] === "\n") { $line++; }
                $i++;
            }
            if (!$closed) { $errors[] = "$label: unterminated template literal near line $line"; }
            $prevSignificant = '`'; $lastLineOfPrev = $line;
            continue;
        }

        if ($c === '/') {
            $canBeRegex = $prevSignificant === ''
                || strpos($regexAllowedAfter, $prevSignificant) !== false
                || in_array($prevSignificant, $regexKeywords, true);
            if ($canBeRegex) {
                $i++;
                $inClass = false;
                $closed = false;
                while ($i < $len) {
                    $ch = $js[$i];
                    if ($ch === '\\') { $i += 2; continue; }
                    if ($ch === "\n") { break; }
                    if ($ch === '[') { $inClass = true; }
                    elseif ($ch === ']') { $inClass = false; }
                    elseif ($ch === '/' && !$inClass) { $i++; $closed = true; break; }
                    $i++;
                }
                if ($closed) {
                    while ($i < $len && preg_match('/[a-z]/i', $js[$i])) { $i++; }
                    $prevSignificant = '/'; $lastLineOfPrev = $line;
                    continue;
                }
                $errors[] = "$label: unterminated regex literal near line $line";
                $i++;
                continue;
            }
            $prevSignificant = '/'; $lastLineOfPrev = $line;
            $i++;
            continue;
        }

        if ($c === '{' || $c === '(' || $c === '[') {
            $stack[] = ['char' => $c, 'line' => $line];
            $prevSignificant = $c; $lastLineOfPrev = $line;
            $i++;
            continue;
        }
        if ($c === '}' || $c === ')' || $c === ']') {
            $expected = $pairs[$c];
            $open = array_pop($stack);
            if ($open === null) {
                $errors[] = "$label: unexpected closing '$c' on line $line (nothing was open)";
            } elseif ($open['char'] !== $expected) {
                $errors[] = "$label: closing '$c' on line $line does not match '{$open['char']}' opened on line {$open['line']}";
            }
            $prevSignificant = $c; $lastLineOfPrev = $line;
            $i++;
            continue;
        }

        if (preg_match('/[A-Za-z0-9_$]/', $c)) {
            $start = $i;
            while ($i < $len && preg_match('/[A-Za-z0-9_$]/', $js[$i])) { $i++; }
            $prevSignificant = substr($js, $start, $i - $start);
            $lastLineOfPrev = $line;
            continue;
        }
        $prevSignificant = $c; $lastLineOfPrev = $line;
        $i++;
    }
    foreach ($stack as $open) {
        $errors[] = "$label: '{$open['char']}' opened on line {$open['line']} is never closed";
    }
    return $errors;
}
