<?php

namespace App\Seeding;

/** Reads the original sample topics, lessons and questions in resources/samples/elearning. The layout is in the first file. */
class SampleContent
{
    const FILES = [['level-primary-4', 'subject-mathematics', 'dev.maths'], ['level-primary-4', 'subject-english', 'dev.english'], ['level-junior-secondary-1', 'subject-mathematics', 'dev.maths'], ['level-junior-secondary-1', 'subject-english', 'dev.english'], ['level-primary-1', 'subject-mathematics', 'dev.maths'], ['level-primary-1', 'subject-english', 'dev.english']];

    /** [[week, day, topic, subtopic, objectives, body, questions => [input of Questions::build + picture]]] */
    public static function read(string $level, string $subject, string $folder = 'elearning'): array
    {
        $file = resource_path("samples/$folder/".str_replace(['level-', 'subject-'], '', "$level-$subject").'.txt');
        $days = [];
        $topic = '';
        foreach (file($file, FILE_IGNORE_NEW_LINES) as $n => $line) {
            if ($line === '' || $line[0] === ';') {
                continue;
            }
            if (preg_match('/^# (.+)$/', $line, $m)) {
                $topic = $m[1];
            } elseif (preg_match('/^## (\d)\.(\d) ([^|]+) \| (.+)$/', $line, $m)) {
                $days[] = ['week' => (int) $m[1], 'day' => (int) $m[2], 'topic' => $topic, 'subtopic' => trim($m[3]), 'objectives' => str_replace('; ', "\n", $m[4]), 'body' => [], 'questions' => []];
            } else {
                $day = &$days[array_key_last($days)];
                if (preg_match('/^[smtan] \| /', $line)) {
                    $day['questions'][] = self::question($line, basename($file).' line '.($n + 1));
                } else {
                    $day['body'][] = $line;
                }
                unset($day);
            }
        }

        return array_map(fn ($d) => ['body' => self::html($d['body'])] + $d, $days);
    }

    private static function question(string $line, string $where): array
    {
        $p = array_map('trim', explode(' | ', $line));
        [$type, $body] = [array_shift($p), array_shift($p)];
        $q = ['picture' => null, 'explanation' => array_pop($p), 'marks' => 1, 'difficulty' => 'medium'];
        if (str_starts_with($body, '{')) {
            // {diagram | description} text: the cut above split it in two.
            [$alt, $text] = explode('} ', array_shift($p), 2);
            $q['picture'] = [trim(substr($body, 1)), $alt];
            $body = $text;
        }
        $q['body'] = $body;
        switch ($type) {
            case 's':
            case 'm':
                $q['type'] = $type === 's' ? 'single' : 'multiple';
                $q['options'] = array_map(fn ($o) => ['text' => ltrim($o, '*'), 'correct' => str_starts_with($o, '*')], $p);
                $type === 'm' && $q['marks'] = 2;
                break;
            case 't':
                $q += ['type' => 'boolean', 'truth' => $p[0] === 'T' ? '1' : '0'];
                $q['difficulty'] = 'easy';
                break;
            case 'a':
                $q += ['type' => 'short', 'accepted' => explode(' / ', $p[0])];
                break;
            default:
                [$value, $give] = explode(' ~ ', $p[0]) + [1 => '0'];
                $q += ['type' => 'numeric', 'value' => $value, 'tolerance' => $give];
        }
        if (in_array($type, ['t', 'a', 'n'], true) && count($p) !== 1) {
            throw new \RuntimeException("The question in $where has the wrong number of parts.");
        }

        return $q;
    }

    private static function html(array $lines): string
    {
        $out = '';
        foreach ($lines as $i => $line) {
            $text = substr($line, 2);
            $safe = fn ($t) => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $t);
            if ($line[0] === '-') {
                $out .= (($lines[$i - 1][0] ?? '') === '-' ? '' : '<ul>').'<li>'.$safe($text).'</li>'.(($lines[$i + 1][0] ?? '') === '-' ? '' : '</ul>');
            } elseif ($line[0] === '=') {
                $out .= '<p>\['.$safe($text).'\]</p>';
            } elseif ($line[0] === 'T') {
                $rows = array_map(fn ($r) => array_map('trim', explode(';', $r)), explode(' / ', $text));
                $row = fn ($cells, $tag) => '<tr>'.implode('', array_map(fn ($c) => "<$tag>".$safe($c)."</$tag>", $cells)).'</tr>';
                $out .= '<table><thead>'.$row(array_shift($rows), 'th').'</thead><tbody>'.implode('', array_map(fn ($r) => $row($r, 'td'), $rows)).'</tbody></table>';
            } else {
                $out .= '<p>'.$safe($text).'</p>';
            }
        }

        return $out;
    }
}
