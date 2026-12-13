<?php

namespace OpenAustralia\TWFY\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns the parts of an address into what they name, such as a chamber or a member, before the controller runs.
 *
 * Laravel's SubstituteBindings does this, but the public pages skip the web group, and Laravel leaves out the group's
 * middleware, SubstituteBindings and its subclasses among them, so these routes call the router's binding themselves.
 */
class BindRouteParameters {

    /**
     * Takes the router that knows the bindings.
     */
    public function __construct(private readonly Router $router) {
    }

    /**
     * Fills in the route's parameters, then carries on.
     *
     * @param \Illuminate\Http\Request $request
     *   The request.
     * @param \Closure(\Illuminate\Http\Request): \Symfony\Component\HttpFoundation\Response $next
     *   The rest of the request.
     */
    public function handle(Request $request, \Closure $next): Response {
        $route = $request->route();
        $this->router->substituteBindings($route);
        $this->router->substituteImplicitBindings($route);

        return $next($request);
    }

}
