<?php
namespace Nibiru;
/**
 * Class    errorController
 * @project Nibiru Framework
 * @desc    Soft 404 error page handler for unreachable pages. Activated by the
 *          dispatcher when no controller matches the route and the [ENGINE]
 *          keys error_controller/error_template are configured.
 * @author  Claude Code / Stephan Kasdorf
 * @package Nibiru
 */

use Nibiru\Adapter\Controller;

class errorController extends Controller
{
    private string $requestedUri = '';

    public function __construct()
    {
        // Store the originally requested URI before routing to error
        $this->requestedUri = $_SERVER['REQUEST_URI'] ?? '/';
    }

    public function pageAction()
    {
        // Set HTTP status code to 404 (while still rendering the page - soft 404)
        http_response_code(404);

        // Assign error-specific variables.
        // [PLEASE SPECIFY] the action links of your application: secondaryUrl/
        // secondaryLabel render an optional second button (e.g. your catalogue
        // or shop page), contactUrl the contact button; unset = button hidden.
        View::assign([
            'requestedUri' => htmlspecialchars($this->requestedUri, ENT_QUOTES, 'UTF-8'),
            'errorCode' => '404',
            'errorTitle' => 'Seite nicht gefunden',
            'errorMessage' => 'Die angeforderte Seite konnte leider nicht gefunden werden.',
            'errorSuggestion' => 'Die Seite wurde möglicherweise verschoben, gelöscht oder existiert nicht mehr.',
            'metaRobots' => 'noindex, follow',
            'homeUrl' => '/',
            'contactUrl' => '/kontakt',
            'secondaryUrl' => '/',
            'secondaryLabel' => '[SECONDARY PAGE]',
            'css' => Config::getInstance()->getConfig()[View::NIBIRU_SETTINGS]["smarty.css"],
            'js' => Config::getInstance()->getConfig()[View::NIBIRU_SETTINGS]["smarty.js"]
        ]);
    }

    public function navigationAction()
    {
        JsonNavigation::getInstance()->loadJsonNavigationArray();
    }
}
