/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';
import L from 'leaflet';
import 'leaflet/dist/leaflet.min.css';

/*
 * Carte d'un trajet (US-29). Chargée seulement sur les pages qui ont une carte (lazy).
 * Les données viennent du serveur (TripMapReader) : étapes, tracé routier ou null, tuiles et mention.
 * Repères dessinés (circleMarker), sans images : pas de chemin d'icône à résoudre sans bundler.
 */
export default class extends Controller {
    static values = { stops: Array, route: Array, tileUrl: String, attribution: String };

    connect() {
        const routeColor = getComputedStyle(this.element).getPropertyValue('--color-route').trim() || '#0e5e63';
        // zoomSnap fin : le cadrage serre le tracé au lieu d'arrondir au niveau de zoom entier inférieur.
        this.map = L.map(this.element, { scrollWheelZoom: false, attributionControl: false, zoomSnap: 0.25 });
        L.control.attribution({ prefix: false }).addTo(this.map);
        const tiles = L.tileLayer(this.tileUrlValue, { attribution: this.attributionValue, maxZoom: 18 }).addTo(this.map);
        // US-30 : tuiles injoignables ; la carte reste utilisable (tracé, repères) et une note le dit, une fois.
        tiles.once('tileerror', () => {
            const note = this.element.closest('.trip-map')?.querySelector('.trip-map-tiles-down');
            if (note) {
                note.hidden = false;
            }
        });

        const stops = this.stopsValue.map((stop) => [stop.lat, stop.lng]);
        const layers = [];
        if (this.routeValue.length >= 2) {
            // GeoJSON : [longitude, latitude] ; Leaflet : [latitude, longitude].
            layers.push(L.polyline(this.routeValue.map(([lng, lat]) => [lat, lng]), { color: routeColor, weight: 5, opacity: 0.85 }));
        } else {
            layers.push(L.polyline(stops, { color: routeColor, weight: 3, opacity: 0.8, dashArray: '6 8' }));
        }
        this.stopsValue.forEach((stop) => {
            const end = stop.role !== 'stop';
            layers.push(L.circleMarker([stop.lat, stop.lng], {
                radius: end ? 8 : 6,
                color: routeColor,
                weight: 3,
                fillColor: end ? routeColor : '#ffffff',
                fillOpacity: 1,
            }).bindTooltip(stop.name, { direction: 'top', offset: [0, -6] }));
        });

        const group = L.featureGroup(layers).addTo(this.map);
        this.map.fitBounds(group.getBounds(), { padding: [24, 24] });
    }

    disconnect() {
        this.map?.remove();
        this.map = null;
    }
}
