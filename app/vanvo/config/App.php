<?php
class App {
    /**
     * Allowlist of HTTP actions and the methods each accepts ('GET' also accepts HEAD). A public method that
     * is not listed here cannot be called from a URL. Every POST needs a valid CSRF token: the router checks
     * it, so a new action cannot forget it. An action that writes business data must be POST only, or branch
     * on POST before writing. See docs/AUTHORIZATION.md and docs/HTTP_SECURITY.md before adding an entry.
     */
    private const ROUTES = [
        'home'       => ['index' => 'GET'],
        'users'      => ['login' => 'GET POST', 'logout' => 'POST', 'profile' => 'GET POST', 'change_password' => 'GET POST'],
        'dashboard'  => ['index' => 'GET'],
        'admin'      => ['dashboard' => 'GET'],
        'apartments' => ['index' => 'GET', 'add_bulk' => 'GET POST', 'edit' => 'GET POST', 'basement' => 'GET POST',
                         'dashboard' => 'GET'],
        'buildings'  => ['index' => 'GET', 'add' => 'GET POST', 'edit' => 'GET POST', 'delete' => 'POST'],
        'managers'   => ['index' => 'GET', 'assign' => 'GET POST', 'import' => 'POST', 'add' => 'GET POST',
                         'edit' => 'GET', 'update' => 'POST', 'delete' => 'POST', 'reset_password' => 'POST'],
        'residents'  => ['index' => 'GET', 'assign' => 'GET POST', 'assign_direct' => 'POST', 'add' => 'GET POST',
                         'import_view' => 'GET', 'download_sample' => 'GET', 'import' => 'POST', 'detail' => 'GET',
                         'issue_bill' => 'POST', 'confirm_payment' => 'POST', 'save_utility' => 'POST', 'save_services' => 'POST',
                         'save_management' => 'POST', 'edit' => 'GET POST', 'delete' => 'POST', 'unassign' => 'POST',
                         'add_vehicle' => 'POST', 'delete_vehicle' => 'POST', 'get_vehicles_json' => 'GET',
                         'reset_account' => 'POST', 'link_building' => 'POST'],
        'services'   => ['index' => 'GET', 'add' => 'POST', 'update' => 'POST', 'delete' => 'POST'],
        'media'      => ['avatar' => 'GET', 'building' => 'GET'],
        'portal'     => ['bills' => 'GET', 'bill' => 'GET'],
    ];

    /** URLs that existing redirects already use. */
    private const ALIASES = [
        'residents' => ['assign_manager' => 'assign', 'detail_manager' => 'detail'],
    ];

    public function __construct() {
        $url = $this->getUrl();

        $controller = strtolower($url[0] ?? '') ?: 'home';
        $method = strtolower($url[1] ?? '') ?: 'index';
        $method = self::ALIASES[$controller][$method] ?? $method;

        if (!isset(self::ROUTES[$controller]) || !isset(self::ROUTES[$controller][$method])) {
            Auth::deny(404);
        }
        Auth::$expectsJson = ($controller === 'residents' && $method === 'get_vehicles_json');

        $user = Auth::user();
        if ($user && $user->must_change_password
            && !($controller === 'users' && in_array($method, ['change_password', 'logout'], true))) {
            Auth::denyPendingPasswordChange();
        }

        $class = ucfirst($controller) . 'Controllers';
        require_once APPROOT . '/controllers/' . $class . '.php';
        $instance = new $class; // the constructor enforces the role

        $params = array_slice($url, 2);
        if (count($params) < (new ReflectionMethod($instance, $method))->getNumberOfRequiredParameters()) {
            Auth::deny(404);
        }
        $this->enforceMethod(self::ROUTES[$controller][$method]);
        // The only exception: logging out an already expired session has nothing left to protect.
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !($controller === 'users' && $method === 'logout' && !$user)) {
            Csrf::validate();
        }
        call_user_func_array([$instance, $method], $params);
    }

    /** Ends the request with 405. The method is compared exactly; no override header or field is honoured. */
    private function enforceMethod($methods) {
        $allowed = explode(' ', $methods);
        if (in_array('GET', $allowed, true)) $allowed[] = 'HEAD';
        if (in_array($_SERVER['REQUEST_METHOD'], $allowed, true)) return;
        http_response_code(405);
        header('Allow: ' . implode(', ', $allowed));
        header('Content-Type: text/plain; charset=utf-8');
        exit('Method Not Allowed');
    }

    public function getUrl() {
        if (isset($_GET['url']) && is_string($_GET['url'])) {
            $url = rtrim($_GET['url'], '/');
            $url = filter_var($url, FILTER_SANITIZE_URL);
            return explode('/', $url);
        }
        return [];
    }
}
