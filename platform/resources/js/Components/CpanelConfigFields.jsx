import { ExternalLink, KeyRound, Server, ShieldCheck } from 'lucide-react';
import PasswordInput from '@/Components/PasswordInput';
import ToggleSwitch from '@/Components/ToggleSwitch';

const AUTH_MODES = [
    {
        id: 'credentials',
        label: 'Auto-Login',
        description: 'Username & Password',
        icon: KeyRound,
    },
    {
        id: 'whm_token',
        label: 'WHM 1-Click SSO',
        description: 'Passwordless API Token',
        icon: ShieldCheck,
    },
    {
        id: 'url_only',
        label: 'Portal Link',
        description: 'Direct cPanel URL',
        icon: ExternalLink,
    },
];

export default function CpanelConfigFields({
    idPrefix = 'cp',
    data,
    setData,
    errors = {},
    hasPassword = false,
    hasWhmToken = false,
}) {
    const enabled = Boolean(data.cpanel_enabled);
    const mode = data.cpanel_auth_type || 'credentials';

    return (
        <div className="rounded-xl border border-zinc-200/90 bg-zinc-50/70 p-4 space-y-4">
            <ToggleSwitch
                id={`${idPrefix}-enabled`}
                checked={enabled}
                onChange={(next) => setData('cpanel_enabled', next)}
                label="Enable cPanel Hosting Login"
                description="Add a cPanel login button to this website's login popup. Credentials and API tokens are encrypted at rest with AES-256."
                badge={
                    <span className="inline-flex items-center gap-1 rounded bg-[#ff6c2c]/12 px-1.5 py-0.5 text-[10px] font-bold text-[#c2410c]">
                        <Server className="h-2.5 w-2.5" aria-hidden="true" />
                        cPanel
                    </span>
                }
            />

            {enabled && (
                <div className="space-y-4 border-t border-zinc-200/80 pt-4">
                    {/* Auth Mode Selector (Icon Left, Label Right) */}
                    <div className="space-y-1.5">
                        <span className="block text-xs font-semibold text-zinc-700">cPanel Authentication Method</span>
                        <div className="grid gap-2 sm:grid-cols-3" role="group" aria-label="cPanel authentication method">
                            {AUTH_MODES.map((item) => {
                                const Icon = item.icon;
                                const active = mode === item.id;
                                return (
                                    <button
                                        key={item.id}
                                        type="button"
                                        aria-pressed={active}
                                        onClick={() => setData('cpanel_auth_type', item.id)}
                                        className={`flex min-h-[46px] items-center gap-2.5 rounded-xl border px-3 py-2 text-left transition ${
                                            active
                                                ? 'border-zinc-950 bg-zinc-950 text-white shadow-2xs'
                                                : 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50'
                                        }`}
                                    >
                                        <Icon
                                            className={`h-4 w-4 shrink-0 ${active ? 'text-[#ff8a54]' : 'text-zinc-500'}`}
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0">
                                            <span className="block text-xs font-semibold leading-tight">{item.label}</span>
                                            <span className={`block text-[10px] leading-tight ${active ? 'text-zinc-300' : 'text-zinc-500'}`}>
                                                {item.description}
                                            </span>
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Mode: Credentials (Auto-POST) */}
                    {mode === 'credentials' && (
                        <div className="space-y-3">
                            <div className="space-y-1.5">
                                <label htmlFor={`${idPrefix}-url`} className="block text-xs font-semibold text-zinc-800">
                                    cPanel URL <span className="text-rose-600">*</span>
                                </label>
                                <input
                                    id={`${idPrefix}-url`}
                                    type="url"
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={data.cpanel_url || ''}
                                    onChange={(e) => setData('cpanel_url', e.target.value)}
                                    placeholder="https://server.yourdomain.com:2083"
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                                />
                                {errors.cpanel_url && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_url}</p>}
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <label htmlFor={`${idPrefix}-user`} className="block text-xs font-semibold text-zinc-800">
                                        cPanel Username <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id={`${idPrefix}-user`}
                                        type="text"
                                        autoComplete="off"
                                        autoCorrect="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        value={data.cpanel_username || ''}
                                        onChange={(e) => setData('cpanel_username', e.target.value)}
                                        placeholder="e.g. clientcpanel"
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                                    />
                                    {errors.cpanel_username && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_username}</p>}
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor={`${idPrefix}-pass`} className="block text-xs font-semibold text-zinc-800">
                                        cPanel Password {!hasPassword && <span className="text-rose-600">*</span>}
                                    </label>
                                    <PasswordInput
                                        id={`${idPrefix}-pass`}
                                        autoComplete="new-password"
                                        value={data.cpanel_password || ''}
                                        onChange={(e) => setData('cpanel_password', e.target.value)}
                                        placeholder={hasPassword ? 'Saved (encrypted) — enter new to replace' : 'Enter cPanel password'}
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 text-xs"
                                    />
                                    {errors.cpanel_password && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_password}</p>}
                                </div>
                            </div>

                            {hasPassword && (
                                <label className="inline-flex items-center gap-2 text-[11px] font-medium text-zinc-600">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(data.clear_cpanel_password)}
                                        onChange={(e) => setData('clear_cpanel_password', e.target.checked)}
                                    />
                                    <span>Clear saved cPanel password</span>
                                </label>
                            )}
                        </div>
                    )}

                    {/* Mode: WHM API 1-Click SSO Token */}
                    {mode === 'whm_token' && (
                        <div className="space-y-3">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <label htmlFor={`${idPrefix}-whm-url`} className="block text-xs font-semibold text-zinc-800">
                                        WHM Server URL <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id={`${idPrefix}-whm-url`}
                                        type="url"
                                        autoCorrect="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        value={data.cpanel_whm_url || ''}
                                        onChange={(e) => setData('cpanel_whm_url', e.target.value)}
                                        placeholder="https://server.yourdomain.com:2087"
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                                    />
                                    {errors.cpanel_whm_url && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_whm_url}</p>}
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor={`${idPrefix}-whm-user`} className="block text-xs font-semibold text-zinc-800">
                                        WHM Username <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id={`${idPrefix}-whm-user`}
                                        type="text"
                                        autoComplete="off"
                                        value={data.cpanel_whm_username || ''}
                                        onChange={(e) => setData('cpanel_whm_username', e.target.value)}
                                        placeholder="root or reseller user"
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                                    />
                                    {errors.cpanel_whm_username && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_whm_username}</p>}
                                </div>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <label htmlFor={`${idPrefix}-cp-target-user`} className="block text-xs font-semibold text-zinc-800">
                                        Target cPanel Username <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id={`${idPrefix}-cp-target-user`}
                                        type="text"
                                        autoComplete="off"
                                        value={data.cpanel_username || ''}
                                        onChange={(e) => setData('cpanel_username', e.target.value)}
                                        placeholder="e.g. clientacct"
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                                    />
                                    {errors.cpanel_username && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_username}</p>}
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor={`${idPrefix}-whm-token`} className="block text-xs font-semibold text-zinc-800">
                                        WHM API Token {!hasWhmToken && <span className="text-rose-600">*</span>}
                                    </label>
                                    <PasswordInput
                                        id={`${idPrefix}-whm-token`}
                                        autoComplete="new-password"
                                        value={data.cpanel_whm_api_token || ''}
                                        onChange={(e) => setData('cpanel_whm_api_token', e.target.value)}
                                        placeholder={hasWhmToken ? 'Saved (encrypted) — enter new to replace' : 'Paste WHM Manage API Token'}
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                                    />
                                    {errors.cpanel_whm_api_token && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_whm_api_token}</p>}
                                </div>
                            </div>

                            <p className="text-[11px] text-zinc-500">
                                Creates a single-use passwordless session via WHM API 1 (<code className="font-mono">create_user_session</code>). Grant the token the <code className="font-mono">create-user-session</code> privilege in WHM &rarr; Manage API Tokens.
                            </p>

                            {hasWhmToken && (
                                <label className="inline-flex items-center gap-2 text-[11px] font-medium text-zinc-600">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(data.clear_cpanel_whm_api_token)}
                                        onChange={(e) => setData('clear_cpanel_whm_api_token', e.target.checked)}
                                    />
                                    <span>Clear saved WHM API token</span>
                                </label>
                            )}
                        </div>
                    )}

                    {/* Mode: Portal URL Only */}
                    {mode === 'url_only' && (
                        <div className="space-y-1.5">
                            <label htmlFor={`${idPrefix}-portal-url`} className="block text-xs font-semibold text-zinc-800">
                                cPanel Portal URL <span className="text-rose-600">*</span>
                            </label>
                            <input
                                id={`${idPrefix}-portal-url`}
                                type="url"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={data.cpanel_url || ''}
                                onChange={(e) => setData('cpanel_url', e.target.value)}
                                placeholder="https://clientdomain.com:2083"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                            />
                            <p className="text-[11px] text-zinc-500">
                                Opens the cPanel login page in a new tab with full ShieldPass audit logging.
                            </p>
                            {errors.cpanel_url && <p role="alert" className="text-xs text-rose-600">{errors.cpanel_url}</p>}
                        </div>
                    )}

                    {/* Employee Access Policy */}
                    <div className="border-t border-zinc-200/80 pt-3">
                        <ToggleSwitch
                            id={`${idPrefix}-allow-emp`}
                            checked={Boolean(data.cpanel_allow_employees)}
                            onChange={(next) => setData('cpanel_allow_employees', next)}
                            label="Allow Assigned Employees to Use cPanel Login"
                            description="When On, employees granted access to this website can also launch cPanel from the login popup. Turn Off to restrict cPanel access to Admins and Project Managers only."
                        />
                    </div>
                </div>
            )}
        </div>
    );
}
