(function () {
 'use strict';
 const root = document.querySelector('.cg-panorama-layout');
 if (!root) return;
 const data = JSON.parse(root.querySelector('#cgPanoramaData').textContent);
 const card = root.querySelector('.cg-map-card');
 const viewport = root.querySelector('.cg-viewport');
 const world = root.querySelector('.cg-world');
 const image = world.querySelector('img');
 const controls = [...root.querySelectorAll('[data-area]')];
 const pins = [...root.querySelectorAll('[data-area-pin]')];
 const sprites = [...root.querySelectorAll('[data-sprite]')];
 const actors = [];
 for (const route of data.routes || []) {
  if (!['vehicle', 'training'].includes(route.type) || route.evidence !== 'illustration_reviewed_route' || route.points.length < 2) continue;
  const distances = [];
  let total = 0;
  for (let index = 1; index < route.points.length; index++) {
   const a = route.points[index - 1], b = route.points[index];
   total += Math.hypot((a[0] - b[0]) * 3, a[1] - b[1]);
   distances.push(total);
  }
  if (!total) continue;
  const element = document.createElement('span');
  element.className = 'cg-actor cg-actor-' + route.type;
  element.setAttribute('aria-hidden', 'true');
  element.style.left=route.points[0][0]+'%';
  element.style.top=route.points[0][1]+'%';
  world.append(element);
  actors.push({element, route, distances, total});
 }
 let animationFrame = 0, inView = true, elapsed = 0, lastFrame = 0;
 function animate(time) {
  animationFrame = 0;
  if (document.hidden || !inView || !motion.checked) { lastFrame = 0; return; }
  if (lastFrame) elapsed += Math.min(100, time - lastFrame);
  lastFrame = time;
  for (const actor of actors) {
   const distance = (elapsed / 1000 / actor.route.duration % 1) * actor.total;
   const index = Math.max(0, actor.distances.findIndex(value => value >= distance));
   const start = index ? actor.distances[index - 1] : 0;
   const fraction = (distance - start) / (actor.distances[index] - start || 1);
   const a = actor.route.points[index], b = actor.route.points[index + 1];
   actor.element.style.left = (a[0] + (b[0] - a[0]) * fraction) + '%';
   actor.element.style.top = (a[1] + (b[1] - a[1]) * fraction) + '%';
   actor.element.style.transform = 'translate(-50%,-50%) rotate(' + Math.atan2((b[1] - a[1]) * height, (b[0] - a[0]) * width) + 'rad)';
  }
  animationFrame = requestAnimationFrame(animate);
 }
 function resumeAnimation() {
  cancelAnimationFrame(animationFrame);
  animationFrame = 0;
  lastFrame = 0;
  if (actors.length && inView && !document.hidden && motion.checked) animationFrame = requestAnimationFrame(animate);
 }
 const pointers = new Map();
 let width = 0, height = 0, scale = 1, base = 1, x = 0, y = 0;
 let area = data.focus || '', moved = false, drag = null;
 let pinch = null;
 function paint() {
  const clamp = (v, low, high) => Math.max(low, Math.min(high, v));
  x = width * scale <= viewport.clientWidth ? (viewport.clientWidth - width * scale) / 2
   : clamp(x, viewport.clientWidth - width * scale, 0);
  y = height * scale <= viewport.clientHeight ? (viewport.clientHeight - height * scale) / 2
   : clamp(y, viewport.clientHeight - height * scale, 0);
  world.style.setProperty('--cg-inverse-scale', 1 / scale);
  world.style.transform = 'translate(' + x + 'px,' + y + 'px) scale(' + scale + ')';
 }
 function zoom(factor, cx = viewport.clientWidth / 2, cy = viewport.clientHeight / 2) {
  const next = Math.max(base, Math.min(base * 4, scale * factor));
  const ratio = next / scale;
  x = cx - (cx - x) * ratio;
  y = cy - (cy - y) * ratio;
  scale = next;
  paint();
 }
 function fit() {
  if (!image.naturalWidth) return;
  width = image.naturalWidth;
  height = image.naturalHeight;
  world.style.width = width + 'px';
  world.style.height = height + 'px';
  base = (viewport.clientWidth < 650 ? Math.max : Math.min)(viewport.clientWidth / width, viewport.clientHeight / height);
  const view = data.areas[area]?.view || {x: viewport.clientWidth < 650 ? 35 : 50, y: 50, zoom: 1};
  // The projection stays fixed. Only this viewport translation and scale change.
  scale = base * view.zoom;
  if (area) scale = Math.max(scale, Math.min(viewport.clientWidth / width, viewport.clientHeight / height) * 1.7);
  x = viewport.clientWidth / 2 - width * view.x / 100 * scale;
  y = viewport.clientHeight / 2 - height * view.y / 100 * scale;
  paint();
 }
 function choose(role, updateUrl = true) {
  area = Object.hasOwn(data.areas, role) ? role : '';
  for (const button of controls) button.setAttribute('aria-pressed', String(button.dataset.area === area));
  for (const pin of pins) pin.setAttribute('aria-pressed', String(pin.dataset.areaPin === area));
  for (const sprite of sprites) sprite.setAttribute('aria-pressed', String(sprite.dataset.sprite === area));
  const selected = data.areas[area];
  root.querySelector('[data-area-title]').textContent = selected?.name || 'Vereinsgelände (Gesamt)';
  root.querySelector('[data-area-description]').textContent = selected
   ? selected.name + ' · ' + (selected.level == null ? 'Veröffentlichter Standort' : 'Stufe ' + selected.level)
     + ' · Ausschnitt der stilisierten Vereinswelt.'
   : Object.values(data.areas).map(item => item.name).join(', ') + ' in einer gemeinsamen Vereinswelt.';
  const link = root.querySelector('[data-area-details]');
  const details = controls.find(button => button.dataset.area === area);
  if (details) link.href = details.dataset.details;
  if (updateUrl) {
   const url = new URL(location.href);
   url.searchParams.set('focus', area || 'all');
   if (selected) url.searchParams.set('site', selected.site);
   history.replaceState(null, '', url);
  }
  fit();
 }
 controls.forEach(button => button.addEventListener('click', () => choose(button.dataset.area)));
 sprites.forEach(button => button.addEventListener('click', () => choose(button.dataset.sprite)));
 pins.forEach(button => button.addEventListener('click', () => { if (!moved) choose(button.dataset.areaPin); }));
 viewport.addEventListener('pointerdown', event => {
  if (event.target.closest('button')) return;
  viewport.setPointerCapture(event.pointerId);
  pointers.set(event.pointerId, {x: event.clientX, y: event.clientY});
  drag = {x: event.clientX, y: event.clientY};
  moved = false;
  if (pointers.size === 2) {
   const [a, b] = [...pointers.values()];
   pinch = {distance: Math.hypot(a.x - b.x, a.y - b.y), scale};
  }
 });
 viewport.addEventListener('pointermove', event => {
  if (!pointers.has(event.pointerId)) return;
  pointers.set(event.pointerId, {x: event.clientX, y: event.clientY});
  if (pointers.size === 2 && pinch?.distance > 0) {
   const [a, b] = [...pointers.values()], rect = viewport.getBoundingClientRect();
   zoom(pinch.scale * Math.hypot(a.x - b.x, a.y - b.y) / pinch.distance / scale,
    (a.x + b.x) / 2 - rect.left, (a.y + b.y) / 2 - rect.top);
   moved = true;
  } else if (drag) {
   const dx = event.clientX - drag.x, dy = event.clientY - drag.y;
   if (Math.hypot(dx, dy) > 2) moved = true;
   x += dx; y += dy; paint();
  }
  drag = {x: event.clientX, y: event.clientY};
 });
 function release(event) {
  pointers.delete(event.pointerId);
  drag = pointers.size ? [...pointers.values()][0] : null;
  pinch = null;
  setTimeout(() => {moved=false;},0);
 }
 viewport.addEventListener('pointerup', release);
 viewport.addEventListener('pointercancel', release);
 viewport.addEventListener('wheel', event => {
  event.preventDefault();
  const rect = viewport.getBoundingClientRect();
  zoom(Math.exp(-event.deltaY * .0015), event.clientX - rect.left, event.clientY - rect.top);
 }, {passive: false});
 viewport.addEventListener('keydown', event => {
  if (event.target !== viewport) return;
  const moves = {ArrowLeft: [40, 0], ArrowRight: [-40, 0], ArrowUp: [0, 40], ArrowDown: [0, -40]};
  if (moves[event.key]) { x += moves[event.key][0]; y += moves[event.key][1]; paint(); }
  else if (event.key === '+' || event.key === '=') zoom(1.2);
  else if (event.key === '-') zoom(1 / 1.2);
  else if (event.key === 'Home') choose('');
  else return;
  event.preventDefault();
 });
 root.querySelectorAll('[data-map]').forEach(button => button.addEventListener('click', () => {
  switch (button.dataset.map) {
   case 'in': zoom(1.25); break;
   case 'out': zoom(.8); break;
   case 'reset': choose(''); break;
   case 'fullscreen':
    if (document.fullscreenElement === card) document.exitFullscreen?.();
    else card.requestFullscreen?.().catch(() => {});
    break;
  }
 }));
 root.querySelector('[data-art-light]').addEventListener('change', event => card.dataset.light = event.target.value);
 root.querySelector('[data-art-weather]').addEventListener('change', event => card.dataset.weather = event.target.value);
 const motion = root.querySelector('[data-art-motion]');
 motion.checked = !matchMedia('(prefers-reduced-motion:reduce)').matches;
 card.classList.toggle('no-motion', !motion.checked);
 motion.addEventListener('change', () => {card.classList.toggle('no-motion', !motion.checked);resumeAnimation();});
 function visibility() { card.classList.toggle('cg-paused', document.hidden);resumeAnimation(); }
 document.addEventListener('visibilitychange', visibility);
 const observer = new ResizeObserver(fit);
 observer.observe(viewport);
 const visible = new IntersectionObserver(entries => {inView=entries[0].isIntersecting;card.classList.toggle('cg-paused', document.hidden || !inView);resumeAnimation();});
 visible.observe(card);
 image.addEventListener('load', fit);
 choose(area, false);
 const began = Date.now(), server = Number(root.dataset.now) * 1000;
 function tick() {
  if (document.hidden) return;
  root.querySelector('[data-local-clock]').textContent = new Intl.DateTimeFormat('de-DE', {
   timeZone: root.dataset.timezone, hour: '2-digit', minute: '2-digit'
  }).format(new Date(server + Date.now() - began)) + ' Uhr';
  root.querySelector('[data-local-date]').textContent = new Intl.DateTimeFormat('de-DE', {timeZone:root.dataset.timezone,weekday:'short',day:'2-digit',month:'short',year:'numeric'}).format(new Date(server + Date.now() - began));
 }
 tick();
 const clock = setInterval(tick, 30000);
 window.addEventListener('pagehide', () => { clearInterval(clock);cancelAnimationFrame(animationFrame); observer.disconnect(); visible.disconnect(); });
})();
