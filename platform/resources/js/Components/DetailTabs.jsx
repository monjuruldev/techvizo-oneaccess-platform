import { useEffect, useId, useRef, useState } from 'react';

function TabPanel({ tabId, isSelected, onBeforeMatch, children }) {
    const panelRef = useRef(null);

    useEffect(() => {
        const el = panelRef.current;
        if (!el) return;

        if (isSelected) {
            el.removeAttribute('hidden');
        } else {
            el.setAttribute('hidden', 'until-found');
        }
    }, [isSelected]);

    useEffect(() => {
        const el = panelRef.current;
        if (!el) return undefined;

        const handleBeforeMatch = () => {
            onBeforeMatch();
        };

        el.addEventListener('beforematch', handleBeforeMatch);
        return () => el.removeEventListener('beforematch', handleBeforeMatch);
    }, [onBeforeMatch]);

    return (
        <div
            ref={panelRef}
            role="tabpanel"
            aria-labelledby={tabId}
            hidden={!isSelected}
        >
            <div className="pt-4">{children}</div>
        </div>
    );
}

export default function DetailTabs({ ariaLabel, tabs = [], defaultTab = null }) {
    const baseId = useId();
    const firstId = defaultTab || tabs[0]?.id || '';
    const [activeId, setActiveId] = useState(firstId);
    const tabRefs = useRef({});

    const selectTab = (id, moveFocus = false) => {
        setActiveId(id);
        const btn = tabRefs.current[id];
        if (btn) {
            if (moveFocus) {
                btn.focus();
            }
            if (typeof btn.scrollIntoView === 'function') {
                btn.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
        }
    };

    const handleKeyDown = (e, idx) => {
        if (!tabs.length) return;
        let nextIndex = null;
        if (e.key === 'ArrowRight') {
            nextIndex = (idx + 1) % tabs.length;
        } else if (e.key === 'ArrowLeft') {
            nextIndex = (idx - 1 + tabs.length) % tabs.length;
        } else if (e.key === 'Home') {
            nextIndex = 0;
        } else if (e.key === 'End') {
            nextIndex = tabs.length - 1;
        }

        if (nextIndex !== null) {
            e.preventDefault();
            selectTab(tabs[nextIndex].id, true);
        }
    };

    return (
        <div className="rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-2xs">
            <div
                role="tablist"
                aria-label={ariaLabel}
                className="oa-tablist items-center gap-1 border-b border-zinc-200"
            >
                {tabs.map((tab, idx) => {
                    const Icon = tab.icon;
                    const tabId = `${baseId}-tab-${tab.id}`;
                    const isSelected = activeId === tab.id;

                    return (
                        <button
                            key={tab.id}
                            ref={(el) => {
                                tabRefs.current[tab.id] = el;
                            }}
                            type="button"
                            role="tab"
                            id={tabId}
                            aria-selected={isSelected}
                            tabIndex={isSelected ? 0 : -1}
                            onClick={() => selectTab(tab.id)}
                            onKeyDown={(e) => handleKeyDown(e, idx)}
                            className="oa-tab inline-flex min-h-[42px] items-center gap-2 px-3.5 text-xs font-semibold whitespace-nowrap"
                        >
                            {Icon && <Icon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />}
                            <span>{tab.label}</span>
                            {typeof tab.count === 'number' && (
                                <span
                                    className={`rounded-full px-1.5 py-0.5 text-[10px] font-semibold tabular-nums ${
                                        isSelected ? 'bg-zinc-900 text-white' : 'bg-zinc-100 text-zinc-600'
                                    }`}
                                >
                                    {tab.count}
                                </span>
                            )}
                        </button>
                    );
                })}
            </div>

            <div>
                {tabs.map((tab) => (
                    <TabPanel
                        key={tab.id}
                        tabId={`${baseId}-tab-${tab.id}`}
                        isSelected={activeId === tab.id}
                        onBeforeMatch={() => selectTab(tab.id)}
                    >
                        {tab.content}
                    </TabPanel>
                ))}
            </div>
        </div>
    );
}
