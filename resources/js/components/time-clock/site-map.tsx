import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useRef } from 'react';

export type MapSite = {
    name: string;
    latitude: number;
    longitude: number;
    radius: number;
};

/** The whole country, until there is a site to look at. */
const PHILIPPINES: L.LatLngTuple = [12.4, 122.5];
const COUNTRY_ZOOM = 5;
const SITE_ZOOM = 17;

const pin = (isSelected: boolean) =>
    L.divIcon({
        className: '',
        iconSize: [18, 18],
        html: `<span style="display:block;width:18px;height:18px;border-radius:9999px;border:3px solid #fff;box-shadow:0 0 0 1.5px #111;background:${isSelected ? '#d4af37' : '#111'}"></span>`,
    });

/** A map with every site. A click or a drag moves the selected one. */
export default function SiteMap({
    sites,
    selected,
    onPlace,
}: {
    /** Null for a site that has no place yet, so that the order stays. */
    sites: (MapSite | null)[];
    selected: number;
    onPlace: (latitude: number, longitude: number) => void;
}) {
    const container = useRef<HTMLDivElement>(null);
    const map = useRef<L.Map>(undefined);
    const layer = useRef<L.LayerGroup>(undefined);
    const place = useRef(onPlace);
    const current = sites[selected] ?? null;
    const latitude = current?.latitude;
    const longitude = current?.longitude;

    useEffect(() => {
        place.current = onPlace;
    });

    useEffect(() => {
        if (!container.current) {
            return;
        }

        const created = L.map(container.current, {
            center: PHILIPPINES,
            zoom: COUNTRY_ZOOM,
            // Scrolling the page should not zoom the map.
            scrollWheelZoom: false,
        });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a> contributors',
        }).addTo(created);
        created.on('click', ({ latlng }) => {
            const { lat, lng } = latlng.wrap();
            place.current(lat, lng);
        });
        created.on('focus', () => created.scrollWheelZoom.enable());
        created.on('blur', () => created.scrollWheelZoom.disable());
        map.current = created;
        layer.current = L.layerGroup().addTo(created);

        const resize = new ResizeObserver(() => created.invalidateSize());
        resize.observe(container.current);

        return () => {
            resize.disconnect();
            created.remove();
        };
    }, []);

    useEffect(() => {
        layer.current?.clearLayers();

        sites.forEach((site, index) => {
            if (!site || !layer.current) {
                return;
            }

            const isSelected = index === selected;
            const center: L.LatLngTuple = [site.latitude, site.longitude];
            const circle = L.circle(center, {
                radius: site.radius,
                color: isSelected ? '#b08a24' : '#111',
                weight: 2,
                fillColor: '#d4af37',
                fillOpacity: isSelected ? 0.25 : 0.12,
                interactive: false,
            }).addTo(layer.current);
            const marker = L.marker(center, {
                icon: pin(isSelected),
                draggable: isSelected,
                title: site.name,
                alt: site.name,
            }).addTo(layer.current);
            marker.on('drag', () => circle.setLatLng(marker.getLatLng()));
            marker.on('dragend', () => {
                const { lat, lng } = marker.getLatLng().wrap();
                place.current(lat, lng);
            });
        });
    }, [sites, selected]);

    // Look at the selected site, but keep the zoom the person chose.
    useEffect(() => {
        if (latitude !== undefined && longitude !== undefined && map.current) {
            map.current.setView(
                [latitude, longitude],
                Math.max(map.current.getZoom(), SITE_ZOOM),
                { animate: false },
            );
        }
    }, [selected, latitude, longitude]);

    return (
        <div
            ref={container}
            role="application"
            aria-label="Map of the work sites"
            // Leaflet stacks its parts high, so keep them below menus.
            className="isolate h-80 w-full rounded-lg border sm:h-[26rem]"
        />
    );
}
