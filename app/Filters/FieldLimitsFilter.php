<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Adds public/assets/js/field-limits.js to every HTML page that has a form field with a
 * character limit, so going over the limit shows an error message instead of cutting the text.
 *
 * A form can also say which table it saves to: <form data-limit-table="staff">. Its fields then
 * get the limit of the column with the same name (VARCHAR/CHAR size from the database), so
 * fields without a maxlength are checked too.
 */
class FieldLimitsFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $type = $response->getHeaderLine('Content-Type');
        if ($type !== '' && ! str_contains($type, 'text/html')) {
            return;
        }
        $body = (string) $response->getBody();
        $at   = strripos($body, '</body>');
        if ($at === false || str_contains($body, 'field-limits.js')) {
            return;
        }
        $tables = [];
        if (preg_match_all('/data-limit-table="([a-z0-9_,\s]+)"/i', $body, $m)) {
            foreach ($m[1] as $list) {
                foreach (explode(',', $list) as $t) {
                    $tables[trim($t)] = true;
                }
            }
        }
        if (! $tables && stripos($body, 'maxlength') === false) {
            return;
        }
        $tag = '';
        if ($tables) {
            $tag .= '<script>window.FIELD_LIMITS = ' . json_encode($this->limits(array_keys($tables)), JSON_HEX_TAG) . ';</script>';
        }
        $tag .= '<script src="' . base_url('assets/js/field-limits.js') . '?v=2" defer></script>';
        $response->setBody(substr($body, 0, $at) . $tag . substr($body, $at));
    }

    /** [table => [column => max characters]] for the VARCHAR / CHAR columns of these tables. */
    private function limits(array $tables): array
    {
        $key = 'field_limits_' . md5(implode(',', $tables));
        if (($hit = cache($key)) !== null) {
            return $hit;
        }
        $out = [];
        try {
            $db   = db_connect();
            $rows = $db->table('information_schema.columns')
                ->select('table_name AS t, column_name AS c, character_maximum_length AS n')
                ->where('table_schema', $db->getDatabase())
                ->whereIn('table_name', $tables)
                ->whereIn('data_type', ['varchar', 'char'])
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $out[$r['t']][$r['c']] = (int) $r['n'];
            }
        } catch (\Throwable $e) {
            return [];
        }
        cache()->save($key, $out, 3600);

        return $out;
    }
}
