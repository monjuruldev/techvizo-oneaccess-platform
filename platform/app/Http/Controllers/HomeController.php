<?php

namespace App\Http\Controllers;

use App\Models\PluginRelease;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->boolean('register')) {
            return redirect()->route('register');
        }

        $platformName = SystemSetting::getValue('platform_name', config('shieldpass.platform_name', 'ShieldPass'));

        $pluginVersion = (string) config('shieldpass.plugin_version', '1.3.0');
        try {
            $activeRelease = PluginRelease::currentActive();
            if ($activeRelease && $activeRelease->version) {
                $pluginVersion = (string) $activeRelease->version;
            }
        } catch (\Throwable) {
            // Fallback cleanly if plugin_releases is unavailable
        }

        $initialModal = $request->boolean('login') ? 'login' : null;

        return Inertia::render('Home/Index', [
            'platformName' => $platformName ?: 'ShieldPass',
            'pluginVersion' => $pluginVersion,
            'initialModal' => $initialModal,
            'isAuthenticated' => $request->user() !== null,
        ]);
    }
}
