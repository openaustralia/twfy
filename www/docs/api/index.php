<?php

/**
 * @file
 */

include_once __DIR__.'/../../includes/easyparliament/init.php';
include_once __DIR__.'/../../includes/postcode.php';

include_once 'api_functions.php';

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;

$methods = api_get_methods();

// @todo: Need to override error handling.

if ($q_method = get_http_var('method')) {
    // Pages on other sites may call the API from a browser. A browser asks first when the key is in a header.
    header('Access-Control-Allow-Origin: *');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        header('Access-Control-Allow-Headers: Authorization');
        http_response_code(204);
        exit;
    }
    if (get_http_var('docs')) {
        $key = 'DOCS';
    } else {
        try {
            $key = api_request_key();
        } catch (UnexpectedValueException $e) {
            api_error($e->getMessage());
            exit;
        }
        if ($key === null) {
            api_error('No API key provided. Please see http://www.openaustralia.org/api/key for more information.', 401);
            exit;
        }
        $problem = api_key_problem($key);
        if ($problem !== null) {
            api_error($problem, 401);
            exit;
        }
    }
    $match = 0;
    $matched_method = '';
    foreach ($methods as $method => $data) {
        if (strtolower($q_method) == strtolower($method)) {
            $matched_method = $method;
            api_log_call($key);
            $match++;
            if (get_http_var('docs')) {
                $_GET['verbose'] = 1;
                ob_start();
            }
            foreach ($data['parameters'] as $parameter) {
                if ($q_param = trim(get_http_var($parameter))) {
                    $match++;
                    // Options only modify an earlier parameter. Keep the existing error body.
                    if (in_array($parameter, $data['options'] ?? [], true)) {
                        api_error('API call not yet functional');
                        break;
                    }
                    include_once 'api_'.$method.'.php';
                    api_call_user_func_or_error('api_'.$method.'_'.$parameter, [$q_param], 'API call not yet functional', 'api');
                    break;
                }
            }
            if ($match == 1 && (get_http_var('output') || ! get_http_var('docs'))) {
                if ($data['required']) {
                    api_error('No parameter provided to function "'.
                        htmlspecialchars($q_method).
                        '". Possible choices are: '.
                        implode(', ', $data['parameters']));
                } else {
                    include_once 'api_'.$method.'.php';
                    api_call_user_func_or_error('api_'.$method, [], 'API call not yet functional', 'api');
                    break;
                }
            }
            break;
        }
    }
    if (! $match) {
        api_log_call($key);
        http_response_code(404);
        api_front_page('Unknown function "'.$q_method.
            '". Possible functions are: '.
            implode(', ', array_keys($methods)));
    } else {
        if (get_http_var('docs')) {
            $explorer = ob_get_clean();
            api_documentation_front($matched_method, $explorer);
        }
    }
} else {
    api_front_page();
}

/**
 * A function's documentation, with an explorer that calls it and shows what came back.
 *
 * @param  string  $method
 *                          The function's name, such as getSenators.
 * @param  string  $explorer
 *                            What the explorer's call returned, or an empty string before it has been used.
 */
function api_documentation_front(string $method, string $explorer): void
{
    global $PAGE, $this_page, $DATA;
    $methods = api_get_methods();
    $this_page = 'api_doc_front';
    $DATA->set_page_metadata($this_page, 'title', "$method function");

    include_once 'api_'.$method.'.php';
    ob_start();
    api_call_user_func_or_error('api_'.$method.'_front', [], 'No documentation yet', 'html');
    $docs = ob_get_clean();

    $values = [];
    foreach ($methods[$method]['parameters'] as $parameter) {
        $values[$parameter] = (string) get_http_var($parameter);
    }
    $output = get_http_var('output') ?: 'js';
    $query = http_build_query(array_filter($values, fn (string $value): bool => $value !== '') + ['output' => $output]);

    $PAGE->page_start();
    echo twfy_laravel()->make('view')->make('api.docs', [
        'method' => $method,
        'methods' => $methods,
        'docs' => $docs,
        'values' => $values,
        'output' => $output,
        'explorer' => $explorer,
        'explorerUrl' => 'https://www.openaustralia.org.au/api/'.$method.'?'.$query,
    ])->render();
    $PAGE->page_end();
}

/**
 * The API's front page, with an error above it when a request named no known function.
 */
function api_front_page(string $error = ''): void
{
    global $PAGE, $this_page, $THEUSER;
    $this_page = 'api_front';
    $PAGE->page_start();
    echo twfy_laravel()->make('view')->make('api.index', [
        'error' => $error,
        'methods' => api_get_methods(),
        'signedIn' => $THEUSER->loggedin(),
        'states' => UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS) ? State::cases() : [],
    ])->render();
    $PAGE->page_end();
}
