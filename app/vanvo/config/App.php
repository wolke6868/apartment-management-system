<?php
class App {
    /**
     * Allowlist of HTTP actions. A public method that is not listed here cannot be called from a URL.
     * See docs/AUTHORIZATION.md before adding an entry.
     */
    private const ROUTES = [
        'home'       => ['index'],
        'users'      => ['login', 'logout', 'profile', 'change_password'],
        'dashboard'  => ['index'],
        'admin'      => ['dashboard'],
        'apartments' => ['index', 'add_bulk', 'edit', 'basement', 'dashboard'],
        'buildings'  => ['index', 'add', 'edit', 'delete'],
        'managers'   => ['index', 'assign', 'import', 'add', 'edit', 'update', 'delete', 'reset_password'],
        'residents'  => ['index', 'assign', 'assign_direct', 'add', 'import_view', 'download_sample', 'import',
                         'detail', 'confirm_payment', 'save_utility', 'save_services', 'save_management',
                         'edit', 'delete', 'unassign', 'add_vehicle', 'delete_vehicle', 'get_vehicles_json',
                         'reset_account', 'link_building'],
        'services'   => ['index', 'add', 'update', 'delete'],
        'media'      => ['avatar', 'building'],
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

        if (!isset(self::ROUTES[$controller]) || !in_array($method, self::ROUTES[$controller], true)) {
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
        call_user_func_array([$instance, $method], $params);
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
