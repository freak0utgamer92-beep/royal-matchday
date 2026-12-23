const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const context = {window: {}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../js/club-ground-scene-renderer.js'), 'utf8'), context);
const {footprint, projection} = context.window.ClubGround3D;
const rectangle = [{x: 0, y: 0}, {x: 80, y: 0}, {x: 80, y: 60}, {x: 0, y: 60}];
const inner = [{x: 20, y: 20}, {x: 40, y: 20}, {x: 40, y: 40}];
const object = {x: 140, y: 120, width: 80, height: 60, anchor_x: .5, anchor_y: .5, rotation: 90,
  geo: {shapes: [rectangle], screen_holes: [inner]}};
const [outer, hole] = footprint(object);
assert.ok(Math.abs(outer[0].x - 170) < 1e-8 && Math.abs(outer[0].y - 80) < 1e-8);
assert.equal(hole.length, 3);
const zones = [...outer, ...outer.map(point => ({x: point.x + 900, y: point.y + 110}))];
const samples = zones.flatMap(point => [[point, 0], [point, 32]]);
for (const [width, height] of [[390, 480], [1724, 750]]) {
  for (const yaw of [-2, -.25, 1.4]) {
    const project = projection(samples, yaw, .68, width, height, 1);
    for (const [point, z] of samples) {
      const screen = project(point, z);
      assert.ok(screen.x >= width * .05 && screen.x <= width * .95);
      assert.ok(screen.y >= height * .06 && screen.y <= height * .94);
    }
  }
}
console.log('PASS Rotation, Anker, Innenkontur und vollständige Kamerabegrenzung für zwei getrennte Standorte');
