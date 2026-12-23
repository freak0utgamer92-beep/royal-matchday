const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {chromium} = require(process.env.GROUND_PLAYWRIGHT || 'playwright');
const fixtures = path.resolve(process.argv[2]);
const root = path.resolve(__dirname, '..');
const digest = buffer => crypto.createHash('sha256').update(buffer).digest('hex');

async function test() {
  const browser = await chromium.launch({headless: true, executablePath: process.env.GROUND_BROWSER || undefined});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
    const errors = [];
    const assetRequests = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('https://ground.test/**', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/club-ground-asset.php') {
        assetRequests.push(url.search);
        return route.fulfill({status: 404});
      }
      const name = url.pathname.slice(1);
      const file = /^(stadium|club)(-geo)?\.html$/.test(name) ? path.join(fixtures, name) : path.join(root, name);
      return fs.existsSync(file) && fs.statSync(file).isFile()
        ? route.fulfill({path: file}) : route.fulfill({status: 404});
    });
    for (const role of ['stadium', 'club']) {
      await page.goto('https://ground.test/' + role + '-geo.html');
      const canvas = page.locator('[data-ground-spatial] canvas');
      await canvas.waitFor();
      const scene = await page.locator('#cgPublishedScene').evaluate(node => JSON.parse(node.textContent).scene);
      assert.equal(scene.generator.target, role);
      assert.ok(!scene.objects.some(o => o.id === 'photo_site_background'));
      const frame = async () => digest(await canvas.screenshot());
      const pixels = await canvas.evaluate(el => {
        const {data} = el.getContext('2d').getImageData(0, 0, el.width, el.height);
        const colors = new Set();
        let grass = 0;
        for (let i = 0; i < data.length; i += 64) {
          colors.add((data[i] << 16) | (data[i + 1] << 8) | data[i + 2]);
          if (data[i] === 106 && data[i + 1] === 159 && data[i + 2] === 107) grass++;
        }
        return {colors: colors.size, grass};
      });
      assert.ok(pixels.colors > 10 && pixels.grass > 10, 'Spielflächen und weitere Geometrien sind im Canvas sichtbar');
      await canvas.screenshot({path: path.join(fixtures, role + '-gesamt.png')});
      if (role === 'stadium') {
        assert.ok(scene.objects.some(o => /Allianz Arena/i.test(o.geo?.tags?.name || '')));
        assert.ok(!scene.objects.some(o => /^auto_(club|youth)_/.test(o.id)));
      } else {
        const overview = await frame();
        const training = page.getByRole('button', {name: 'Säbener Straße', exact: true});
        const youth = page.getByRole('button', {name: 'FC Bayern Campus', exact: true});
        await training.click();
        assert.equal(await training.getAttribute('aria-pressed'), 'true');
        const trainingFrame = await frame();
        assert.notEqual(trainingFrame, overview);
        await canvas.screenshot({path: path.join(fixtures, 'saebener.png')});
        await youth.click();
        assert.equal(await youth.getAttribute('aria-pressed'), 'true');
        assert.notEqual(await frame(), trainingFrame);
        await canvas.screenshot({path: path.join(fixtures, 'campus.png')});
      }
      const bounds = await canvas.boundingBox();
      const before = await frame();
      await page.mouse.move(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2);
      await page.mouse.down();
      await page.mouse.move(bounds.x + bounds.width / 2 + 80, bounds.y + bounds.height / 2 + 40);
      await page.mouse.up();
      assert.notEqual(await frame(), before, 'Verschieben verändert den festen 2D-Kartenausschnitt');
      const rotated = await frame();
      await page.mouse.wheel(0, -160);
      assert.notEqual(await frame(), rotated, 'Zoom verändert die gerenderte Ansicht');
      const info = page.locator('[data-ground-object]');
      for (let y = 3; y <= 7 && !await info.isVisible(); y++) {
        for (let x = 3; x <= 7 && !await info.isVisible(); x++) {
          await canvas.click({position: {x: bounds.width * x / 10, y: bounds.height * y / 10}});
        }
      }
      assert.match(await info.innerText(), /schematische OSM-Darstellung/);
      console.log('PASS sichtbare feste 2D-Managerkarte, Verschieben, Zoom und Objektauswahl · ' + role);
    }
    assert.deepEqual(assetRequests, []);
    assert.deepEqual(errors, []);
    await page.setViewportSize({width: 390, height: 900});
    assert.ok(await page.locator('[data-ground-spatial] canvas').isVisible());
    const assetPolicy = await page.evaluate(() => {
      const scene = {
        geo: {}, layers: [{id: 'buildings', visible: false}],
        objects: [
          {id: 'photo_site_background', kind: 'image', layer: 'background', asset_id: 97},
          {id: 'verified', geo: {category: 'building'}, original_architecture: true, asset_id: 43},
          {id: 'unknown', geo: {category: 'building'}, original_architecture: false, asset_id: 31}
        ]
      };
      const render = ClubGroundRenderer.geographicScene(scene);
      return {ids: render.objects.map(o => o.id), graphics: render.objects.map(o => o.asset_id),
        layerVisible: render.layers[0].visible, savedPhoto: scene.objects[0].asset_id};
    });
    assert.deepEqual(assetPolicy,{ids:['verified','unknown'],graphics:[43,0],layerVisible:true,savedPhoto:97});
    console.log('PASS drei benannte Geodatenansichten und keine Fotohintergrund-Anfrage');
    await page.setViewportSize({width:1672,height:941});
    await page.goto('https://ground.test/stadium.html');
    const panorama=page.locator('.cg-panorama-card');
    await page.locator('.cg-terrain').evaluate(image=>image.decode());
    await page.screenshot({path:path.join(fixtures,'bayern-panorama-desktop.png'),fullPage:true});
    assert.equal(await page.locator('[data-area]').count(),4);
    assert.equal(await page.locator('[data-sprite]').count(),3);
    await page.locator('[data-sprite] img').evaluateAll(images=>Promise.all(images.map(image=>image.decode())));
    const actor=page.locator('.cg-actor-vehicle');
    const firstPosition=await actor.getAttribute('style');
    await page.waitForTimeout(250);
    assert.notEqual(await actor.getAttribute('style'),firstPosition,'Fahrzeug bewegt sich auf der Illustrationsroute');
    const overview=await page.locator('.cg-world').getAttribute('style');
    for(const role of ['stadium','club','youth']){
      const tab=page.locator('[data-area="'+role+'"]');
      await tab.click();
      assert.equal(await tab.getAttribute('aria-pressed'),'true');
      assert.notEqual(await page.locator('.cg-world').getAttribute('style'),overview);
      assert.match(await page.locator('[data-area-title]').innerText(),/Allianz|Säbener|Campus/);
      await panorama.screenshot({path:path.join(fixtures,'panorama-'+role+'.png')});
    }
    await page.locator('[data-area=""]').click();
    const beforeZoom=await page.locator('.cg-world').getAttribute('style');
    await page.getByRole('button',{name:'Vergrößern',exact:true}).click();
    assert.notEqual(await page.locator('.cg-world').getAttribute('style'),beforeZoom);
    assert.ok(!(await page.locator('.cg-world').getAttribute('style')).includes('rotate'));
    await page.locator('.cg-artwork-footer summary').click();
    await page.locator('[data-art-weather]').selectOption('rain');
    assert.equal(await panorama.getAttribute('data-weather'),'rain');
    await page.locator('[data-art-motion]').uncheck();
    assert.match(await panorama.getAttribute('class'),/no-motion/);
    const stopped=await actor.getAttribute('style');
    await page.waitForTimeout(150);
    assert.equal(await actor.getAttribute('style'),stopped,'Animation lässt sich tatsächlich anhalten');
    const detailsLink=await page.locator('[data-area-details]').getAttribute('href');
    assert.match(detailsLink,/ground_tab=facilities/);
    await page.setViewportSize({width:390,height:844});
    await page.evaluate(()=>window.scrollTo(0,0));
    await page.screenshot({path:path.join(fixtures,'bayern-panorama-mobile.png'),fullPage:true});
    assert.ok(await page.locator('.cg-panorama-card').isVisible());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth));
    assert.deepEqual(errors,[]);
    console.log('PASS vier Panoramaansichten, fester Blickwinkel, Zoom, Wetter, Gebäudedetails und Mobilansicht');
  } finally {
    await browser.close();
  }
}
test().catch(error => {console.error(error); process.exitCode = 1;});
