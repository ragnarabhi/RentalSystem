// Leaflet map picker used on the add/edit listing pages.
// Click the map or drag the pin; the chosen point is written into the two
// read-only lat/lng inputs so the form submits it with everything else.

let map;
let marker;
let latInput;
let lngInput;

// latFieldId / lngFieldId are the input element ids ('latInput', 'lngInput').
// defaultLat / defaultLng are used only if the inputs are still empty.
function initMapPicker(latFieldId, lngFieldId, defaultLat, defaultLng) {
  latInput = document.getElementById(latFieldId);
  lngInput = document.getElementById(lngFieldId);

  // Use whatever is already in the inputs (an existing listing on the edit page)
  // and fall back to the defaults otherwise.
  const curLat = latInput ? parseFloat(latInput.value) : null;
  const curLng = lngInput ? parseFloat(lngInput.value) : null;
  const startLat = (curLat || defaultLat);
  const startLng = (curLng || defaultLng);

  map = L.map('map').setView([startLat, startLng], 14);

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap contributors',
    maxZoom: 19
  }).addTo(map);

  marker = L.marker([startLat, startLng], { draggable: true }).addTo(map);
  marker.bindPopup('Listing location').openPopup();

  // Dragging the pin updates the inputs.
  marker.on('dragend', function(e) {
    const pos = e.target.getLatLng();
    updateCoords(pos.lat, pos.lng);
  });

  // Clicking anywhere on the map moves the pin there and updates the inputs.
  map.on('click', function(e) {
    marker.setLatLng(e.latlng).update();
    updateCoords(e.latlng.lat, e.latlng.lng);
  });

  // Make sure the inputs always hold a value, even before the first click.
  updateCoords(startLat, startLng);
}

// Write the coordinates into the inputs, rounded to 6 decimal places.
function updateCoords(lat, lng) {
  if (latInput) latInput.value = lat.toFixed(6);
  if (lngInput) lngInput.value = lng.toFixed(6);
}
