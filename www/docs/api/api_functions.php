<?php

/**
 * @file
 */

include_once __DIR__.'/../../includes/request.php';

use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Database\Eloquent\Model;
use OpenAustralia\TWFY\Models\ApiDailyUsage;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\ApiStat;
use OpenAustralia\TWFY\Models\PersonGuid;
use OpenAustralia\TWFY\Support\Rabx;

/**
 * The METHODS.
 */
function api_get_methods()
{
    return [
        'getDivisions' => [
            // 'parameters' => array('date', 'search', 'latitude', 'longitude', 'distance'),
            'parameters' => ['postcode', 'date', 'search'],
            'required' => false,
            'help' => 'Returns list of electoral divisions',
        ],
        'getRepresentative' => [
            'parameters' => ['id', 'division', 'always_return'],
            'options' => ['always_return'],
            'required' => true,
            'help' => 'Returns main details for a member of the House of Representatives',
        ],
        'getRepresentatives' => [
            'parameters' => ['postcode', 'party', 'date', 'search'],
            'required' => false,
            'help' => 'Returns list of members of the House of Representatives',
        ],
        'getSenator' => [
            'parameters' => ['id'],
            'required' => true,
            'help' => 'Returns details for a Senator',
        ],
        'getSenators' => [
            'parameters' => ['date', 'party', 'state', 'search'],
            'required' => false,
            'help' => 'Returns list of Senators',
        ],
        'getDebates' => [
            'parameters' => ['type', 'date', 'search', 'person', 'gid', 'year', 'order', 'page', 'num'],
            'options' => ['year', 'order', 'page', 'num'],
            'required' => true,
            'help' => 'Returns Debates (either House of Representatives or Senate)',
        ],
        'getHansard' => [
            'parameters' => ['search', 'person', 'order', 'page', 'num'],
            'options' => ['order', 'page', 'num'],
            'required' => true,
            'help' => 'Returns any of the above',
        ],
    ];
}

/**
 * A row's columns as the database stores them, as strings, so API output matches what the old mysqli queries gave
 * rather than the model's casts and native types.
 *
 * @return array<string, string|null>
 *                                    The columns by name, with null for NULL.
 */
function api_row_columns(Model $row): array
{
    return array_map(fn ($value): ?string => $value === null ? null : (string) $value, $row->getAttributes());
}

/**
 * The person_id a caller means, who can give a person_id or a permanent id, even one since replaced.
 *
 * @return string|null
 *                     The person_id, or null for a permanent id nobody has.
 */
function api_person_id(string $id): ?string
{
    if (! str_starts_with($id, PersonGuid::PREFIX)) {
        return $id;
    }

    return PersonGuid::find($id)?->person_id;
}

/**
 * Key-related functions.
 */
function api_log_call(string $key): void
{
    if ($key == 'DOCS') {
        return;
    }
    // Log and count the call together, so a failure leaves neither written
    // and the daily count always matches api_stats.
    DB::transaction(function () use ($key) {
        ApiStat::create([
            'api_key' => $key,
            'ip_address' => ip_address(),
            'query_time' => DB::raw('NOW()'),
            'query' => preg_replace('#key=[A-Za-z0-9]+&?#', '', $_SERVER['REQUEST_URI']),
        ]);

        // Count the call for today (UTC) with an upsert, so the daily count
        // keeps up without a queue.
        $apiKeyId = ApiKey::where('api_key', $key)->value('id');
        if ($apiKeyId !== null) {
            ApiDailyUsage::upsert(
                [['api_key_id' => $apiKeyId, 'date' => gmdate('Y-m-d'), 'count' => 1]],
                ['api_key_id', 'date'],
                ['count' => DB::raw('count + 1')]
            );
        }
    });
}

/**
 * The key a request sent, in an Authorization: Bearer header or the key parameter, or null if it sent none.
 *
 * @throws UnexpectedValueException
 *                                  When the header and the parameter give different keys.
 */
function api_request_key(): ?string
{
    $fromHeader = api_bearer_token();
    $fromParameter = trim((string) get_http_var('key'));
    $fromParameter = $fromParameter === '' ? null : $fromParameter;
    if ($fromHeader !== null && $fromParameter !== null && ! hash_equals($fromHeader, $fromParameter)) {
        throw new UnexpectedValueException('The Authorization header and the key parameter give different API keys.');
    }

    return $fromHeader ?? $fromParameter;
}

/**
 * The token in the request's Authorization: Bearer header, or null if it has none.
 */
function api_bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        $header = array_change_key_case(getallheaders())['authorization'] ?? '';
    }

    return preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches) ? $matches[1] : null;
}

/**
 * Why a key can't be used, as the error the API answers with, or null if it can.
 */
function api_key_problem(string $key): ?string
{
    $apiKey = ApiKey::where('api_key', $key)->first();
    if ($apiKey === null || $apiKey->disabled !== null) {
        return 'Invalid API key.';
    }
    if ($apiKey->isDeleted()) {
        return 'API key deleted.';
    }
    if ($apiKey->isExpired()) {
        return 'API key expired.';
    }

    return null;
}

/**
 * Whether a key can be used.
 */
function api_check_key($key): bool
{
    return api_key_problem((string) $key) === null;
}

function api_key_current_message() {}

/**
 * Front-end sidebar of all methods.
 */
function api_sidebar()
{
    $methods = api_get_methods();
    $sidebar = '<div class="block"><h4>API Functions</h4> <div class="blockbody"><ul>';
    foreach ($methods as $method => $data) {
        $sidebar .= '<li';
        if (isset($data['new'])) {
            $sidebar .= ' style="border-top: solid 1px #999999;"';
        }
        $sidebar .= '>';
        if (! isset($data['working']) || $data['working']) {
            $sidebar .= '<a href="'.WEBPATH.'api/docs/'.$method.'">';
        }
        $sidebar .= $method;
        if (! isset($data['working']) || $data['working']) {
            $sidebar .= '</a>';
        } else {
            $sidebar .= ' - <em>not written yet</em>';
        }
        $sidebar .= '<br>'.$data['help'];
        $sidebar .= '</li>';
    }
    $sidebar .= '</ul></div></div>';
    $sidebar = [
        'type' => 'html',
        'content' => $sidebar,
    ];

    return $sidebar;
}

/**
 * Output functions.
 */
function api_output($arr, $last_mod = null)
{
    $output = get_http_var('output');
    if (! get_http_var('docs')) {
        $cond = api_header($output, $last_mod);
        if ($cond) {
            return;
        }
    }
    if ($output == 'xml') {
        $out = '<?xml version="1.0" encoding="iso-8859-1"?>'."\n";
        $out .= '<result>'.api_output_xml($arr).'</result>';
    } elseif ($output == 'php') {
        $out = api_output_php($arr);
    } elseif ($output == 'rabx') {
        $out = api_output_rabx($arr);
    } else {
        // JS.
        $out = api_output_js($arr);
        $callback = get_http_var('callback');
        if (preg_match('#^[A-Za-z0-9._[\]]+$#', $callback)) {
            $out = "$callback($out)";
        }
    }
    echo $out;
}

function api_header($o, $last_mod = null)
{
    if ($last_mod && array_key_exists('HTTP_IF_MODIFIED_SINCE', $_SERVER)) {
        $t = cond_parse_http_date($_SERVER['HTTP_IF_MODIFIED_SINCE']);
        if (isset($t) && $t >= $last_mod) {
            header('HTTP/1.0 304 Not Modified');
            header('Last-Modified: '.date('r', $last_mod));

            return true;
        }
    }
    if ($o == 'xml') {
        $type = 'text/xml';
    } elseif ($o == 'php') {
        $type = 'text/php';
    } elseif ($o == 'rabx') {
        $type = 'application/octet-stream';
    } else {
        $type = 'text/javascript';
    }
    // $type = 'text/plain';
    header("Content-Type: $type; charset=iso-8859-1");
    if ($last_mod > 0) {
        header('Last-Modified: '.date('r', $last_mod));
    }

    return false;
}

/**
 * Sends an error in the caller's output format.
 *
 * The body stays a top-level error (js, xml, php or rabx). The status is
 * 400 unless the caller names another. A documentation page captures the
 * body, so it keeps its own status.
 *
 * @param  string  $e
 *                     The error message.
 * @param  int  $status
 *                       The HTTP status to send with a real API response.
 */
function api_error(string $e, int $status = 400): void
{
    if (! get_http_var('docs')) {
        http_response_code($status);
    }
    api_output(['error' => $e]);
}

function api_output_php($arr)
{
    $out = serialize($arr);
    if (get_http_var('verbose')) {
        $out = str_replace(';', ";\n", $out);
    }

    return $out;
}

function api_output_rabx($arr)
{
    $out = Rabx::encode($arr);
    if (get_http_var('verbose')) {
        $out = str_replace(',', ",\n", $out);
    }

    return $out;
}

$api_xml_arr = 0;

function api_output_xml($v, $k = null)
{
    global $api_xml_arr;
    $verbose = get_http_var('verbose') ? "\n" : '';
    if (is_array($v)) {
        if (count($v) && array_keys($v) === range(0, count($v) - 1)) {
            $elt = 'match';
            $api_xml_arr++;
            $out = "<$elt>";
            $out .= implode("</$elt>$verbose<$elt>", array_map('api_output_xml', $v));
            $out .= "</$elt>$verbose";

            return $out;
        }
        $out = '';
        foreach ($v as $k => $vv) {
            $out .= "<$k>";
            $out .= api_output_xml($vv, $k);
            $out .= "</$k>$verbose";
        }

        return $out;
    } elseif (is_bool($v)) {
        return $v ? 'true' : 'false';
    } elseif (is_null($v)) {
        return '';
    } else {
        return htmlspecialchars($v);
    }
}

function api_output_js($v, $level = 0)
{
    $verbose = get_http_var('verbose') ? "\n" : '';
    if (is_array($v)) {
        // PHP arrays are both JS arrays and objects.
        if (count($v) && array_keys($v) === range(0, count($v) - 1)) {
            return '['.implode(",$verbose", array_map('api_output_js', $v)).']';
        }
        $out = '{'.$verbose;
        $b = false;
        foreach ($v as $k => $vv) {
            if ($b) {
                $out .= ",$verbose";
            }
            if ($verbose) {
                $out .= str_repeat(' ', ($level + 1) * 2);
                $out .= '"'.$k.'" : ';
            } else {
                $out .= '"'.$k.'":';
            }
            $out .= api_output_js($vv, $level + 1);
            $b = true;
        }
        if ($verbose) {
            $out .= "\n".str_repeat(' ', $level * 2);
        }
        $out .= '}';

        return $out;
    } elseif (is_null($v)) {
        return 'null';
    } elseif (is_string($v)) {
        return '"'.str_replace(
            search: ['\\', '"', "\n", "\t", "\r"],
            replace: ['\\\\', '\\"', '\\n', '\\t', '\\r'],
            subject: $v
        ).'"';
    } elseif (is_bool($v)) {
        return $v ? 'true' : 'false';
    } elseif (is_int($v) || is_float($v)) {
        return $v;
    }
}

/**
 * Call an API function.
 */
function api_call_user_func_or_error($function, $params, $error, $type)
{
    if (function_exists($function)) {
        call_user_func_array($function, $params);
    } elseif ($type == 'api') {
        api_error($error, 500);
    } else {
        echo "<p style='color:#cc0000'>$error</p>";
    }
}

// Used for testing for conditional responses.

$cond_wkday_re = '(Sun|Mon|Tue|Wed|Thu|Fri|Sat)';
$cond_weekday_re = '(Sunday|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday)';
$cond_month_re = '(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)';
$cond_month_map = [
    'Jan' => 1,
    'Feb' => 2,
    'Mar' => 3,
    'Apr' => 4,
    'May' => 5,
    'Jun' => 6,
    'Jul' => 7,
    'Aug' => 8,
    'Sep' => 9,
    'Oct' => 10,
    'Nov' => 11,
    'Dec' => 12,
];

$cond_date1_re = '(\d\d) '.$cond_month_re.' (\d\d\d\d)';
$cond_date2_re = '(\d\d)-'.$cond_month_re.'-(\d\d)';
$cond_date3_re = $cond_month_re.' (\d\d| \d)';

$cond_time_re = '([01][0-9]|2[0-3]):([0-5][0-9]):([0-5][0-9]|6[012])';

function cond_parse_http_date($date)
{
    $H = $M = $S = 0;
    $Y = $m = $d = 0;

    $ma = [];
    global $cond_wkday_re, $cond_weekday_re, $cond_month_re, $cond_month_map,
    $cond_date1_re, $cond_date2_re, $cond_date3_re, $cond_time_re;
    if (preg_match("/^$cond_wkday_re, $cond_date1_re $cond_time_re GMT\$/", $date, $ma)) {
        /* RFC 1123 */
        $d = $ma[2];
        $m = $cond_month_map[$ma[3]];
        $Y = $ma[4];
        $H = $ma[5];
        $M = $ma[6];
        $S = $ma[7];
    } elseif (preg_match("/^$cond_weekday_re, $cond_date2_re $cond_time_re GMT\$/", $date, $ma)) {
        /* RFC 850 */
        $d = $ma[2];
        $m = $cond_month_map[$ma[3]];
        $Y = $ma[4] + ($ma[4] < 50 ? 2000 : 1900); /* XXX */
        $H = $ma[5];
        $M = $ma[6];
        $S = $ma[7];
    } elseif (preg_match("/^$cond_wkday_re $cond_date3_re $cond_time_re (\\d{4})\$/", $date, $ma)) {
        /* asctime(3) */
        $d = preg_replace('/ /', '', $ma[3]);
        $m = $cond_month_map[$ma[2]];
        $Y = $ma[7];
        $H = $ma[4];
        $M = $ma[5];
        $S = $ma[6];
    } else {
        return null;
    }

    return gmmktime($H, $M, $S, $m, $d, $Y);
}
