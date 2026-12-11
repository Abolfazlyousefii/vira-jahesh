import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createInvoiceVisitMap } from '../../resources/js/invoice-visit-map.js';

test('visit map preserves Tehran and western longitude through Mercator conversion', () => {
    const map = createInvoiceVisitMap({});
    for (const level of [4, 14, 18]) {
        map.level = level;
        for (const [latitude, longitude] of [[35.7, 51.4], [40.7, -74], [-33.8, 151.2], [0, 0]]) {
            const pixel = map.world(latitude, longitude);
            const point = map.coordinates(pixel.x, pixel.y);
            assert.ok(Math.abs(point.latitude - latitude) < 0.000001);
            assert.ok(Math.abs(point.longitude - longitude) < 0.000001);
        }
    }
});
