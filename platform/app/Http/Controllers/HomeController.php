<?php

namespace App\Http\Controllers;

use App\Models\PluginRelease;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        $platformName = SystemSetting::getValue('platform_name', config('oneaccess.platform_name', 'ShieldPass'));

        $pluginVersion = (string) config('oneaccess.plugin_version', '1.2.6');
        try {
            $activeRelease = PluginRelease::currentActive();
            if ($activeRelease && $activeRelease->version) {
                $pluginVersion = (string) $activeRelease->version;
            }
        } catch (\Throwable) {
            // Fallback cleanly if plugin_releases is unavailable
        }

        $initialModal = null;
        if ($request->boolean('register')) {
            $initialModal = 'register';
        } elseif ($request->boolean('login')) {
            $initialModal = 'login';
        }

        return Inertia::render('Home/Index', [
            'platformName' => $platformName ?: 'ShieldPass',
            'pluginVersion' => $pluginVersion,
            'initialModal' => $initialModal,
            'isAuthenticated' => $request->user() !== null,
        ]);
    }
}
