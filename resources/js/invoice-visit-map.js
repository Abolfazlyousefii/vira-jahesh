// No geolocation request. Tiles are fetched only after the user opens the map.
export function createInvoiceVisitMap(wire) {
    return {
        shown: false,
        level: 14,
        center: { latitude: 35.7001, longitude: 51.4057 },
        point: null,
        tileError: false,
        resizeObserver: null,
        init() {
            this.resizeObserver = new ResizeObserver(() => { if (this.shown) this.draw(); });
            this.resizeObserver.observe(this.$refs.map);
        },
        destroy() { this.resizeObserver?.disconnect(); },
        world(latitude, longitude) {
            const size = 256 * 2 ** this.level;
            const sine = Math.sin(latitude * Math.PI / 180);
            return { x: (longitude + 180) / 360 * size, y: (0.5 - Math.log((1 + sine) / (1 - sine)) / (4 * Math.PI)) * size };
        },
        coordinates(x, y) {
            const size = 256 * 2 ** this.level;
            return { latitude: Math.atan(Math.sinh(Math.PI * (1 - 2 * y / size))) * 180 / Math.PI, longitude: ((x / size * 360) % 360 + 360) % 360 - 180 };
        },
        openMap() {
            const latitude = Number(wire.visitLatitude), longitude = Number(wire.visitLongitude);
            if (wire.visitLatitude !== '' && wire.visitLongitude !== '' && Number.isFinite(latitude) && Number.isFinite(longitude) && Math.abs(latitude) <= 85 && Math.abs(longitude) <= 180) {
                this.point = { latitude, longitude };
                this.center = { ...this.point };
            }
            this.shown = true;
            this.$nextTick(() => this.draw());
        },
        draw() {
            const map = this.$refs.map;
            const center = this.world(this.center.latitude, this.center.longitude);
            const left = center.x - map.clientWidth / 2, top = center.y - map.clientHeight / 2;
            const fragment = document.createDocumentFragment();
            const count = 2 ** this.level;
            for (let x = Math.floor(left / 256); x <= Math.floor((left + map.clientWidth) / 256); x++) {
                for (let y = Math.floor(top / 256); y <= Math.floor((top + map.clientHeight) / 256); y++) {
                    if (y < 0 || y >= count) continue;
                    const tile = document.createElement('img');
                    tile.alt = '';
                    tile.referrerPolicy = 'strict-origin-when-cross-origin';
                    tile.addEventListener('error', () => { this.tileError = true; }, { once: true });
                    tile.src = `https://tile.openstreetmap.org/${this.level}/${((x % count) + count) % count}/${y}.png`;
                    tile.style.left = `${x * 256 - left}px`;
                    tile.style.top = `${y * 256 - top}px`;
                    fragment.appendChild(tile);
                }
            }
            this.$refs.tiles.replaceChildren(fragment);
            this.$refs.marker.hidden = !this.point;
            if (this.point) {
                const pixel = this.world(this.point.latitude, this.point.longitude);
                this.$refs.marker.style.left = `${pixel.x - left}px`;
                this.$refs.marker.style.top = `${pixel.y - top}px`;
            }
        },
        pick(event) {
            if (event.target.closest('button,a')) return;
            const rect = this.$refs.map.getBoundingClientRect();
            const center = this.world(this.center.latitude, this.center.longitude);
            const point = this.coordinates(center.x - rect.width / 2 + event.clientX - rect.left, center.y - rect.height / 2 + event.clientY - rect.top);
            if (Math.abs(point.latitude) > 85) return;
            this.point = point;
            wire.set('visitLatitude', point.latitude.toFixed(6), false);
            wire.set('visitLongitude', point.longitude.toFixed(6), false);
            this.draw();
        },
        pan(x, y) {
            const pixel = this.world(this.center.latitude, this.center.longitude);
            const next = this.coordinates(pixel.x + x, pixel.y + y);
            if (Math.abs(next.latitude) <= 85) this.center = next;
            this.draw();
        },
        zoom(direction) { this.level = Math.max(4, Math.min(18, this.level + direction)); this.draw(); },
    };
}
