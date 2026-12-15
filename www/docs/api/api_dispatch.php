<?php

/**
 * @file
 * Answers the API's routes for ApiController.
 */

/**
 * Answers a call to one of the API's functions, in the format the output variable asks for.
 *
 * @param string $name
 *   The function's name, in any case.
 * @param string $key
 *   The API key the call came with, already checked.
 */
function api_call(string $name, string $key): void {
    api_log_call($key);
    $method = api_find_method($name);
    if ($method === null) {
        api_unknown_function($name);
        return;
    }
    api_run($method, $name, true);
}

/**
 * One function's documentation, with what its explorer returns when the request gives it something to call.
 *
 * @param string $name
 *   The function's name, in any case.
 */
function api_documentation(string $name): void {
    $method = api_find_method($name);
    if ($method === null) {
        api_unknown_function($name);
        return;
    }
    // The output functions read these, to leave out headers and give the full result.
    $_GET['docs'] = '1';
    $_GET['verbose'] = 1;
    ob_start();
    api_run($method, $name, (bool) get_http_var('output'));
    api_documentation_front($method, (string) ob_get_clean());
}

/**
 * The function with this name, ignoring case, as api_get_methods() names it, or null if there is none.
 */
function api_find_method(string $name): ?string {
    foreach (array_keys(api_get_methods()) as $method) {
        if (strtolower($name) === strtolower($method)) {
            return $method;
        }
    }
    return null;
}

/**
 * Runs a function with the first of its parameters the request gives.
 *
 * @param string $method
 *   The function, as api_get_methods() names it.
 * @param string $name
 *   The function's name as the request gave it, for the error.
 * @param bool $withoutParameter
 *   Whether to run it, or say which parameter it needs, when the request gives none.
 */
function api_run(string $method, string $name, bool $withoutParameter): void {
    $data = api_get_methods()[$method];
    foreach ($data['parameters'] as $parameter) {
        if ($value = trim(get_http_var($parameter))) {
            // Options only modify an earlier parameter. Keep the existing error body.
            if (in_array($parameter, $data['options'] ?? [], true)) {
                api_error('API call not yet functional');
                return;
            }
            include_once __DIR__ . '/api_' . $method . '.php';
            api_call_user_func_or_error('api_' . $method . '_' . $parameter, [$value], 'API call not yet functional', 'api');
            return;
        }
    }
    if (!$withoutParameter) {
        return;
    }
    if ($data['required']) {
        api_error('No parameter provided to function "' . htmlspecialchars($name) . '". Possible choices are: ' . implode(', ', $data['parameters']));
        return;
    }
    include_once __DIR__ . '/api_' . $method . '.php';
    api_call_user_func_or_error('api_' . $method, [], 'API call not yet functional', 'api');
}

/**
 * The front page, answering 404, listing the functions there are.
 */
function api_unknown_function(string $name): void {
    http_response_code(404);
    api_front_page('Unknown function "' . htmlspecialchars($name) . '". Possible functions are: ' . implode(', ', array_keys(api_get_methods())));
}

/**
 *
 */
function api_documentation_front($method, $explorer) {
    global $PAGE, $this_page, $DATA;
    $methods = api_get_methods();
    $this_page = 'api_doc_front';
    $DATA->set_page_metadata($this_page, 'title', "$method function");
    $PAGE->page_start();
    $PAGE->stripe_start();
    include_once __DIR__ . '/api_' . $method . '.php';
    print '<p align="center"><strong>http://www.openaustralia.org/api/' . $method . '</strong></p>';
    api_call_user_func_or_error('api_' . $method . '_front', [], 'No documentation yet', 'html');
    ?>
    <h4>Explorer</h4>
    <p>Try out this function without writing any code!</p>
    <form method="get" action="?#output">
        <p>
            <?php foreach ($methods[$method]['parameters'] as $parameter) {
                print $parameter . ': <input type="text" name="' . $parameter . '" value="';
                if ($val = get_http_var($parameter)) {
                    print htmlspecialchars($val);
                }
                print '" size="30"><br>';
            }
            ?>
            Output:
            <input id="output_js" type="radio" name="output" value="js" <?php if (get_http_var('output') == 'js' || !get_http_var('output')) {
                print ' checked';
           } ?>>
            <label for="output_js">JS</label>
            <input id="output_xml" type="radio" name="output" value="xml" <?php if (get_http_var('output') == 'xml') {
                print ' checked';
           } ?>>
            <label for="output_xml">XML</label>
            <input id="output_php" type="radio" name="output" value="php" <?php if (get_http_var('output') == 'php') {
                print ' checked';
           } ?>>
            <label for="output_php">Serialised PHP</label>
            <input id="output_rabx" type="radio" name="output" value="rabx" <?php if (get_http_var('output') == 'rabx') {
                print ' checked';
           } ?>>
            <label for="output_rabx">RABX</label>

            <input type="submit" value="Go">
        </p>
    </form>
    <?php
    if ($explorer) {
        $qs = [];
        foreach ($methods[$method]['parameters'] as $parameter) {
            if (get_http_var($parameter)) {
                $qs[] = htmlspecialchars(rawurlencode($parameter) . '=' . urlencode(get_http_var($parameter)));
            }
        }
        print '<h4><a name="output"></a>Output</h4>';
        print '<p>URL for this: <strong>http://www.openaustralia.org/api/';
        print $method . '?' . implode('&amp;', $qs) . '&amp;output=' . get_http_var('output') . '</strong></p>';
        print '<pre>' . htmlspecialchars($explorer) . '</pre>';
    }
    $sidebar = api_sidebar();
    $PAGE->stripe_end([$sidebar]);
    $PAGE->page_end();
}

/**
 *
 */
function api_front_page($error = '') {
    global $PAGE, $this_page, $THEUSER;
    $methods = api_get_methods();
    $this_page = 'api_front';
    $PAGE->page_start();
    $PAGE->stripe_start();
    if ($error) {
        print "<p style='color: #cc0000'>$error</p>";
    }
    ?>

    <p>Welcome to OpenAustralia's API section, where you can learn how to query our database for information.</p>

    <h3>Overview</h3>

    <ol style="font-size:130%">
        <li>
            <?php if ($THEUSER->loggedin()) { ?>
                <a href="key">Get an API key (or view stats of existing keys)</a>.
            <?php } else {
                ?>
                <a href="key">Get an API key</a>.
            <?php } ?>
        <li>All requests are made by GETting a particular URL with a number of parameters. <em>key</em> is required;
            <em>output</em> is optional, and defaults to <kbd>js</kbd>.
    </ol>

    <p align="center">
        <strong>http://www.openaustralia.org/api/<em>function</em>?key=<em>key</em>&amp;output=<em>output</em>&amp;<em>other_variables</em></strong>
    </p>

    <p>The current version of the API is <em>1.0.0</em>. If we make changes to the
        API functions, we'll increase the version number and make it an argument so you
        can still use the old version.</p>

    <table>
        <tr valign="top">
            <td width="60%">

                <h3>Outputs</h3>
                <p>The <em>output</em> argument can take any of the following values:
                <ul>
                    <li><strong>xml</strong>. XML. The root element is result.</li>
                    <li><strong>php</strong>. Serialized PHP, that can be turned back into useful information with the
                        unserialize() command. Quite useful in Python as well, using <a
                            href="http://hurring.com/code/python/serialize/">PHPUnserialize</a>.</li>
                    <li><strong>js</strong>. A JavaScript object. You can provide a callback
                        function with the <em>callback</em> variable, and then that function will be
                        called with the data as its argument.</li>
                    <li><strong>rabx</strong>. "RPC over Anything But XML".</li>
                </ul>

            </td>
            <td>

                <h3>Errors</h3>

                <p>If there's an error, either in the arguments provided or in trying to perform the request,
                    this is returned as a top-level error string, ie. in XML it returns
                    <code>&lt;result&gt;&lt;error&gt;ERROR&lt;/error&gt;&lt;/result&gt;</code>;
                    in JS <code>{"error":"ERROR"}</code>;
                    and in PHP and RABX a serialised array containing one entry with key <code>error</code>.

            </td>
        </tr>
    </table>

    <h3>Licensing</h3>

    <p>
        Parliamentary material (that's data returned from getDebates and
        getHansard), is Copyright Commonwealth of Australia and is
        <a href="https://www.aph.gov.au/Help/Disclaimer_Privacy_Copyright#c">provided by them</a>
        under a <a href="http://creativecommons.org/licenses/by-nc-nd/3.0/au/">
            Creative Commons 3.0 Attribution-NonCommercial-NoDerivs</a> licence.
    </p>

    <p>Our own data - lists of members of the House of Representatives, Senators, electoral divisions and so on - is
        available
        under the <a href="http://creativecommons.org/licenses/by-sa/2.5/">Creative
            Commons Attribution-ShareAlike license version 2.5</a>.</p>

    <p>Low volume, non-commercial use of the API service itself is free. Please
        <a href="/contact">contact us</a> for commercial use, or if you are about
        to use the service on a large scale.
    </p>

    <h3>Bindings</h3>

    <ul>
        <li><a href="https://github.com/henare/openaustralia-api/">Ruby</a>, by <a href="http://www.acooper.org/">Alex
                Cooper</a>, updated by <a href="https://www.henaredegan.com/">Henare Degan</a></li>
        <li><a href="https://pypi.python.org/pypi/openaustralia">Python</a>, by Chris Nilsson</li>
    </ul>

    <p>In adapting the API of TheyWorkForYou to OpenAustralia we've had to make a number of modifications which means that
        the language bindings developed for the <a href="http://theyworkforyou.com/api">TheyWorkForYou API</a> won't
        directly work with the OpenAustralia API. If anyone wishes to adapt them or write new bindings, please
        do so, let us know and we'll link to it here. You might want to <a
            href="https://groups.google.com/group/openaustralia-dev">join the OpenAustralia community mailing list</a>
        to discuss things.</p>

    <h3>Examples</h3>

    <ul>
        <li><a href="http://code.google.com/p/poli-press/">PoliPress</a> is a <a
                href="https://www.wordpress.org/">WordPress</a> plugin that lets you quote members of parliament and search
            the Australian Hansard from within your WordPress blog.</li>
        <li><a href="https://github.com/henare/oa4wp/">OpenAustralia for WordPress</a> is another WordPress plugin. It
            displays your MP's most recent speeches on your blog.</li>
    </ul>

    <?php
    $sidebar = api_sidebar();
    $PAGE->stripe_end([$sidebar]);
    $PAGE->page_end();
}
