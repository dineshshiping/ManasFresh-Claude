<?php
declare(strict_types=1);

namespace ManasFresh\Install;

/**
 * Split a SQL script into statements. Handles '...' "..." `...` (with backslash and doubled-quote
 * escapes) and -- / # / C-style block comments, including inside multi-row INSERTs.
 * Comments are removed from the returned statements.
 */
final class SqlSplitter
{
    /** @return list<string> */
    public static function split(string $sql): array
    {
        $out = [];
        $buf = '';
        $len = strlen($sql);
        $i = 0;
        while ($i < $len) {
            $c = $sql[$i];
            $n = $i + 1 < $len ? $sql[$i + 1] : '';

            // -- comment (MySQL requires whitespace/control after --) and # comment
            if (($c === '-' && $n === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]) || ord($sql[$i + 2]) < 32)) || $c === '#') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            // /* block */ comment
            if ($c === '/' && $n === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 2;
                $buf .= ' ';
                continue;
            }
            // quoted
            if ($c === "'" || $c === '"' || $c === '`') {
                $q = $c;
                $buf .= $c;
                $i++;
                while ($i < $len) {
                    $ch = $sql[$i];
                    if ($ch === '\\' && $q !== '`' && $i + 1 < $len) {
                        $buf .= $ch . $sql[$i + 1];
                        $i += 2;
                        continue;
                    }
                    if ($ch === $q) {
                        if ($i + 1 < $len && $sql[$i + 1] === $q) { // doubled quote escape
                            $buf .= $ch . $ch;
                            $i += 2;
                            continue;
                        }
                        $buf .= $ch;
                        $i++;
                        break;
                    }
                    $buf .= $ch;
                    $i++;
                }
                continue;
            }
            if ($c === ';') {
                $stmt = trim($buf);
                if ($stmt !== '') {
                    $out[] = $stmt;
                }
                $buf = '';
                $i++;
                continue;
            }
            $buf .= $c;
            $i++;
        }
        $stmt = trim($buf);
        if ($stmt !== '') {
            $out[] = $stmt;
        }
        return $out;
    }

    /** Statement text with quoted strings blanked (for keyword checks). */
    public static function stripLiterals(string $stmt): string
    {
        return (string) preg_replace(["/'(?:[^'\\\\]|\\\\.|'')*'/s", '/"(?:[^"\\\\]|\\\\.|"")*"/s', '/`[^`]*`/'], ["''", '""', '``'], $stmt);
    }
}
