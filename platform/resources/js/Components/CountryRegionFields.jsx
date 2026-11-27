import SearchableSelect from '@/Components/SearchableSelect';
import {
    COUNTRY_OPTIONS,
    REGION_OPTIONS,
    defaultRegionForCountry,
} from '@/data/countriesRegions';

export default function CountryRegionFields({
    idPrefix = 'loc',
    data,
    setData,
    errors = {},
    locationLabel = 'Location / City',
    locationPlaceholder = 'e.g. Dhaka / London / Austin, TX',
}) {
    const handleCountryChange = (val) => {
        const autoRegion = defaultRegionForCountry(val);
        setData((prev) => ({
            ...prev,
            country: val,
            region: autoRegion || prev.region || '',
        }));
    };

    return (
        <div className="grid gap-3.5 sm:grid-cols-3">
            <div className="space-y-1">
                <label htmlFor={`${idPrefix}-country`} className="block text-xs font-semibold text-zinc-700">
                    Country
                </label>
                <SearchableSelect
                    id={`${idPrefix}-country`}
                    name="country"
                    value={data.country || ''}
                    onChange={handleCountryChange}
                    options={COUNTRY_OPTIONS}
                    searchPlaceholder="Search all countries…"
                    emptyText="No country matches search"
                />
                {errors.country && <p className="text-xs text-rose-600">{errors.country}</p>}
            </div>

            <div className="space-y-1">
                <label htmlFor={`${idPrefix}-region`} className="block text-xs font-semibold text-zinc-700">
                    Region
                </label>
                <SearchableSelect
                    id={`${idPrefix}-region`}
                    name="region"
                    value={data.region || ''}
                    onChange={(val) => setData('region', val)}
                    options={REGION_OPTIONS}
                    searchPlaceholder="Search region…"
                    emptyText="No region matches search"
                />
                {errors.region && <p className="text-xs text-rose-600">{errors.region}</p>}
            </div>

            <div className="space-y-1">
                <label htmlFor={`${idPrefix}-location`} className="block text-xs font-semibold text-zinc-700">
                    {locationLabel}
                </label>
                <input
                    id={`${idPrefix}-location`}
                    type="text"
                    value={data.location || ''}
                    onChange={(e) => setData('location', e.target.value)}
                    placeholder={locationPlaceholder}
                    className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                />
                {errors.location && <p className="text-xs text-rose-600">{errors.location}</p>}
            </div>
        </div>
    );
}
