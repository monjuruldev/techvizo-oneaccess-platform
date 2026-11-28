export default function SettingsTabsLayout({
    tabs = [],
    activeTab,
    onChangeTab,
    sidebarFooter = null,
    children,
}) {
    return (
        <div className="grid gap-6 lg:grid-cols-[248px_minmax(0,1fr)] lg:items-start">
            {/* Left-Side Category Navigation Rail (horizontal pill bar on mobile, vertical sticky card on desktop) */}
            <aside aria-label="Settings categories" className="min-w-0 lg:sticky lg:top-24">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-2 shadow-2xs">
                    <p className="hidden px-3 pt-2 pb-2 text-[10px] font-semibold tracking-wider text-zinc-400 uppercase lg:block">
                        Categories
                    </p>
                    <nav className="flex gap-1.5 overflow-x-auto lg:flex-col lg:gap-1 lg:overflow-visible">
                        {tabs.map((tab) => {
                            const Icon = tab.icon;
                            const active = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => onChangeTab(tab.id)}
                                    className={`group flex shrink-0 items-center justify-between gap-2.5 rounded-xl px-3 py-2.5 text-left text-xs font-semibold transition lg:w-full ${
                                        active
                                            ? 'bg-zinc-950 text-white shadow-2xs'
                                            : 'text-zinc-600 hover:bg-zinc-100/80 hover:text-zinc-950'
                                    }`}
                                >
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        {Icon && (
                                            <Icon
                                                className={`h-4 w-4 shrink-0 ${
                                                    active ? 'text-white' : 'text-zinc-400 group-hover:text-zinc-700'
                                                }`}
                                                aria-hidden="true"
                                            />
                                        )}
                                        <span className="min-w-0">
                                            <span className="block truncate">{tab.label}</span>
                                            {tab.description && (
                                                <span
                                                    className={`hidden truncate text-[10px] font-normal lg:block ${
                                                        active ? 'text-zinc-300' : 'text-zinc-400'
                                                    }`}
                                                >
                                                    {tab.description}
                                                </span>
                                            )}
                                        </span>
                                    </span>
                                    {tab.badge !== undefined && tab.badge !== null && (
                                        <span
                                            className={`shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-bold ${
                                                active
                                                    ? 'bg-white/20 text-white'
                                                    : 'bg-zinc-100 text-zinc-700'
                                            }`}
                                        >
                                            {tab.badge}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </nav>
                    {sidebarFooter && (
                        <div className="mt-2 hidden border-t border-zinc-100 pt-2 lg:block">
                            {sidebarFooter}
                        </div>
                    )}
                </div>
            </aside>

            {/* Right Content Pane */}
            <div className="min-w-0 space-y-6">{children}</div>
        </div>
    );
}
