// Explore page map (Leaflet + OpenStreetMap).
// JavaScript only draws the map; distance and sorting are worked out in PHP.

let map;
let markersLayer; // listing pins on the map
let spotsLayer;   // tourist spot / airport pins
let listedCoords = {}; // how many listings we've already seen at each coordinate, for offsetting duplicates

// Called from explore.php with the data already prepared on the server.
function initExploreMap(mapId, listings, spots, originLat, originLng, cityId) {
    // If Leaflet fails for any reason the cards below still work on their own.
    try {
        map = L.map(mapId, {
            zoomControl: true,
            attributionControl: true
        });

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19
        }).addTo(map);

        markersLayer = L.layerGroup().addTo(map);
        spotsLayer = L.layerGroup().addTo(map);

        const stayMarkers = [];
        const offsetStep = 0.002; // rough nudge (about 200m) used when several listings share one spot

        // One pin per listing. Several sample listings sit on the same coordinates,
        // so duplicates get pushed slightly apart in a small pattern so each pin
        // can still be clicked.
        listings.forEach(function(l) {
            const key = l.lat.toFixed(6) + ',' + l.lng.toFixed(6);
            let lat = l.lat;
            let lng = l.lng;

            if (listedCoords[key] !== undefined) {
                listedCoords[key]++;
                const offset = (listedCoords[key] % 4) * offsetStep;
                lat = l.lat + offset;
                lng = l.lng + offset;
            } else {
                listedCoords[key] = 0;
            }

            const marker = L.marker([lat, lng], { title: l.title || 'Listing' })
                .bindPopup('<strong>' + escapeHtml(l.title) + '</strong><br>Listing #' + l.id)
                .addTo(markersLayer);

            stayMarkers.push(marker.getLatLng());
        });

        // Spots and airports use small coloured dots instead of the default pin.
        // Clicking one reloads the page with that spot as the distance origin
        // and jumps to the stays tab.
        spots.forEach(function(s) {
            const color = s.type === 'airport' ? '#dc3545' : '#198754';
            const icon = L.divIcon({
                className: 'custom-spot-marker',
                html: '<div style="background:' + color + ';width:14px;height:14px;border-radius:50%;border:2px solid #fff;box-shadow:0 2px 4px rgba(0,0,0,0.3);"></div>',
                iconSize: [14, 14],
                iconAnchor: [7, 7]
            });

            const marker = L.marker([s.lat, s.lng], { icon: icon, title: s.name })
                .bindPopup('<strong>' + escapeHtml(s.name) + '</strong><br>' + escapeHtml(s.type))
                .addTo(spotsLayer);

            marker.on('click', function() {
                const url = new URL(window.location);
                url.searchParams.set('spot', s.id);
                url.searchParams.delete('tab'); // reset to default
                url.searchParams.set('tab', 'stays');
                window.location.href = url.toString();
            });
        });

        // Zoom to fit the listing pins only; spots/airports can be far away and
        // would otherwise shrink the view too much.
        if (stayMarkers.length > 0) {
            const bounds = L.latLngBounds(stayMarkers);
            map.fitBounds(bounds.pad(0.15));
        } else {
            map.setView([originLat, originLng], 13);
        }

    } catch (e) {
        // Show a small notice instead of a broken empty map box.
        console.warn('Map could not be initialised:', e);
        const mapDiv = document.getElementById(mapId);
        if (mapDiv) {
            mapDiv.innerHTML = '<div class="alert alert-warning">Map unavailable. Listing cards below still work.</div>';
            mapDiv.style.height = 'auto';
        }
    }
}

// Escape text before putting it into a popup's HTML. Uses the browser's own
// textContent -> innerHTML conversion, which handles &, < and >.
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
