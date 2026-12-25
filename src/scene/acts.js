// What happens in each scene. These are the acts of packrscourier.com.np (repo packrs-site-cinematic, resources/js/scene),
// only the ones this app plays.
// t is seconds, dt the last step, gone how far the opening has scrolled away (0 to 1).
import { BoxGeometry, CatmullRomCurve3, Mesh, MeshBasicMaterial, TubeGeometry, Vector3 } from 'three';
import { onBox } from '../lib/box.js';

const V = (x, y, z) => new Vector3(x, y, z);
const { sin, cos, PI, abs, min, max } = Math;
const ease = (n) => n * n * (3 - 2 * n);
const spread = (n, a, b) => ease(min(1, max(0, (n - a) / (b - a))));
/** Keeps where each part started. */
const kept = (list) => list.map((o) => ({ o, at: o.position.clone(), turn: o.rotation.y }));
/** A small stamp: a thing jumps and lands with a squash. */
const rest = new WeakMap();
const jump = async (s, o, high = 0.8) => {
  // A second jump in mid-air still lands where the first one started.
  const me = { y: rest.get(o)?.y ?? o.position.y };
  rest.set(o, me);
  s.go(o.scale, { x: [1, 0.94, 1], y: [1, 1.1, 0.9, 1], z: [1, 0.94, 1] }, { type: 'tween', duration: 0.6 });
  await s.go(o.position, { y: [o.position.y, me.y + high, me.y] }, { type: 'tween', duration: 0.5, ease: ['easeOut', 'easeIn'] });
  if (rest.get(o) === me) { o.position.y = me.y; rest.delete(o); }
};

/** Three lengths of the same street, always with the view in the middle of them. */
const lay = (street, more, long, way) => {
  const x = ((way + long / 2) % long) - long / 2;
  [more[0], street, more[1]].forEach((c, i) => { c.position.x = (i - 1) * long - x; });
};

/** Services: the Packrs yard. Parcels jump into whatever leaves next, and scrolling sends them off. */
function services(s) {
  const [van, truck, scooter] = kept(['van', 'truck', 'scooter'].map(s.get));
  const loads = kept(s.all('p'));
  s.shadow(van.o, 3.1, 5.6);
  s.shadow(truck.o, 3.4, 8);
  s.shadow(scooter.o, 1.2, 2.6);
  const doors = [[van, 2.2], [truck, 2.9], [scooter, 1.3]];
  let n = 0;
  s.repeat(async () => {
    await s.wait(1.5);
    const p = loads[n % loads.length];
    const [to, high] = doors[n % 3];
    n += 1;
    await s.hop(p.o, V(to.o.position.x, high, to.o.position.z), 2.4, 0.75);
    p.o.scale.setScalar(0.001);
    jump(s, to.o, 0.16);
    await s.wait(0.5);
    s.free(p.o.position); s.free(p.o.scale); rest.delete(p.o); p.o.scale.setScalar(0.001);
    p.o.position.copy(p.at);
    await s.go(p.o.scale, { x: 1, y: 1, z: 1 }, { stiffness: 260, damping: 14 });
  });
  s.tick((t, dt, gone) => {
    [van, truck, scooter].forEach((v, i) => {
      const d = spread(gone, 0.05 + i * 0.08, 0.9) * (10 + i * 3);
      v.o.position.x = v.at.x + sin(v.turn) * d;
      v.o.position.z = v.at.z + cos(v.turn) * d;
      v.o.rotation.z = sin(t * 9 + i) * 0.004;
    });
    s.view.yaw = sin(t * 0.25) * 0.05;
  });
  return { tap: (name) => { const o = s.get(name); if (o && name !== 'static') jump(s, o, name.startsWith('p') ? 1.6 : 0.6); else for (const l of loads) jump(s, l.o, 1 + Math.random()); } };
}

/** Same-day: the street never stops, and the day turns to evening as you scroll. */
function sameDay(s) {
  const street = s.get('street');
  const rider = s.get('rider');
  const long = s.about.loop;
  const more = [-1, 1].map(() => { const c = street.clone(); s.scene.add(c); return c; });
  s.shadow(rider, 3, 1.3);
  s.end(() => s.top.style.removeProperty('--dusk'));
  let way = 0;
  let speed = 7;
  s.tick((t, dt, gone) => {
    way = (way + dt * speed) % long;
    lay(street, more, long, way);
    rider.position.y = abs(sin(t * 11)) * 0.035;
    rider.rotation.x = sin(t * 1.3) * 0.05;
    rider.position.z = sin(t * 0.6) * 0.5;
    s.tint('#6a6fae', gone * 1.1 > 1 ? 1 : gone * 1.1);
    s.top.style.setProperty('--dusk', gone.toFixed(3));
    s.view.yaw = -0.12 + sin(t * 0.3) * 0.1;
  });
  return { tap: () => { s.go(7, 22, { type: 'tween', duration: 1.4, repeat: 1, repeatType: 'reverse', onUpdate: (n) => { speed = n; } }); s.go(rider.rotation, { z: [0, 0.32, 0] }, { type: 'tween', duration: 0.9 }); } };
}

/** E-commerce: orders drop out of the shop's screen, ride the belt and fill the van. */
function ecommerce(s) {
  const van = s.get('van');
  const loads = s.all('p');
  s.shadow(van, 3.3, 6);
  const [a, b, c, d] = [V(-3.2, 2.2, -1.4), V(-2.5, 0.95, 0.6), V(4.5, 0.95, 0.6), V(6.4, 1.3, -0.6)];
  let rate = 1;
  s.tick((t, dt, gone) => {
    loads.forEach((o, i) => {
      o.userData.u = ((o.userData.u ?? (i + 0.6) / loads.length) + dt * 0.105 * rate) % 1;
      const u = o.userData.u;
      if (u < 0.14) { const n = u / 0.14; o.position.lerpVectors(a, b, n); o.position.y += sin(n * PI) * 0.7; o.scale.setScalar(min(1, 0.05 + n * 1.2)); o.rotation.y = (1 - n) * 3; }
      else if (u < 0.86) { o.position.lerpVectors(b, c, (u - 0.14) / 0.72); o.scale.setScalar(1); o.rotation.y = 0; }
      else { const n = (u - 0.86) / 0.14; o.position.lerpVectors(c, d, n); o.position.y += sin(n * PI) * 1.1; o.scale.setScalar(max(0.001, 1 - n * n)); if (!o.userData.in && n > 0.8) { o.userData.in = true; jump(s, van, 0.1); } }
      if (u < 0.5) o.userData.in = false;
    });
    van.position.x = 7.3 + spread(gone, 0.25, 0.9) * 12;
    s.view.yaw = sin(t * 0.3) * 0.06;
  });
  return { tap: () => s.go(1, 4.5, { type: 'tween', duration: 1.1, repeat: 1, repeatType: 'reverse', onUpdate: (n) => { rate = n; } }) };
}

/** Pickup: the rider comes to the door, the parcels jump on, and off they go. */
function pickup(s) {
  const bike = s.get('scooter');
  const pin = s.get('pin');
  const loads = kept(s.all('p')).reverse();
  s.shadow(bike, 1.2, 2.8);
  const [stopAt, y] = [bike.position.x, pin.position.y - 2.3];
  s.repeat(async () => {
    await s.wait(0.7);
    for (const l of loads) {
      await s.hop(l.o, V(bike.position.x - 0.72, 1.25, bike.position.z), 1.5, 0.62);
      l.o.scale.setScalar(0.001);
      s.go(bike.position, { y: [0, -0.05, 0] }, { type: 'tween', duration: 0.25 });
    }
    await s.wait(0.35);
    await s.go(bike.position, { x: 17 }, { type: 'tween', duration: 2.1, ease: [0.5, 0, 0.9, 0.6] });
    bike.position.x = -17;
    for (const l of loads) { l.o.position.copy(l.at); s.go(l.o.scale, { x: 1, y: 1, z: 1 }, { stiffness: 260, damping: 13 }); await s.wait(0.18); }
    await s.go(bike.position, { x: stopAt }, { type: 'tween', duration: 2.2, ease: [0.1, 0.5, 0.3, 1] });
  });
  s.tick((t, dt, gone) => { pin.position.y = y + abs(sin(t * 2.4)) * 0.5; pin.rotation.y = t * 1.2; s.view.yaw = sin(t * 0.22) * 0.07 - gone * 0.4; });
  return { tap: () => jump(s, pin, 1.6) };
}

/** Intra-valley: round the ring road between the three old cities. */
function valley(s) {
  const r = s.about.ring;
  const cars = [[s.get('van'), 0, 0.24, 0], [s.get('truck'), PI, 0.17, -PI], [s.get('scooter'), -PI / 2, 0.36, PI / 2]];
  s.shadow(cars[0][0], 1.8, 3.2);
  s.shadow(cars[1][0], 1.5, 3.7);
  s.shadow(cars[2][0], 2.2, 0.9);
  let quick = 1;
  s.tick((t, dt, gone) => {
    for (const c of cars) { c[1] += dt * c[2] * quick; const lane = c === cars[2] ? r - 0.45 : r + 0.25; c[0].position.set(lane * cos(c[1]), 0, -lane * sin(c[1])); c[0].rotation.y = c[1] + c[3]; }
    s.view.yaw = sin(t * 0.16) * 0.28 + gone * 1.1;
    s.view.pitch = gone * 0.35;
  });
  return { tap: (name) => { const o = s.get(name); if (o && name !== 'static') jump(s, o, 1.2); else s.go(1, 5, { type: 'tween', duration: 1, repeat: 1, repeatType: 'reverse', onUpdate: (n) => { quick = n; } }); } };
}

/** Coverage: a parcel flies from Kathmandu to one city after another. */
function coverage(s) {
  const home = s.get('home');
  const pins = s.about.cities.map((c) => s.get(`c_${c}`)).filter(Boolean);
  const clouds = kept(s.all('cloud'));
  const box = new Mesh(new BoxGeometry(0.34, 0.28, 0.34), new MeshBasicMaterial({ color: '#c98f52' }));
  const lid = new Mesh(new BoxGeometry(0.35, 0.29, 0.07), new MeshBasicMaterial({ color: '#fff3c4' }));
  box.add(lid);
  box.visible = false;
  s.scene.add(box);
  const ink = new MeshBasicMaterial({ color: '#0b1b38' });
  let next = null;
  let trail = null;
  const clear = () => { trail?.geometry.dispose(); trail?.removeFromParent(); trail = null; };
  s.end(clear);
  s.repeat(async () => {
    const to = next ?? pins[Math.floor(Math.random() * pins.length)];
    next = null;
    const a = home.position.clone();
    const b = to.position.clone();
    const top = a.clone().lerp(b, 0.5);
    top.y += 1 + a.distanceTo(b) * 0.28;
    const way = new CatmullRomCurve3([a, top, b]);
    clear();
    trail = new Mesh(new TubeGeometry(way, 40, 0.035, 5), ink);
    trail.geometry.setDrawRange(0, 0);
    s.scene.add(trail);
    const all = trail.geometry.index.count;
    box.visible = true;
    await s.go(0, 1, { type: 'tween', duration: 0.9 + a.distanceTo(b) * 0.06, ease: 'easeInOut', onUpdate: (n) => { way.getPoint(n, box.position); box.rotation.y = n * 5; trail?.geometry.setDrawRange(0, Math.floor((all * n) / 30) * 30); } });
    box.visible = false;
    await jump(s, to, 0.7);
    await s.wait(0.5);
  });
  s.tick((t, dt, gone) => {
    clouds.forEach((c, i) => { c.o.position.x = c.at.x + sin(t * 0.12 + i * 2) * 1.8; });
    s.view.yaw = sin(t * 0.2) * 0.13;
    s.view.pitch = gone * 0.4;
    s.view.zoom = 1.08 - gone * 0.24;
  });
  return { tap: (name) => { if (name.startsWith('c_')) next = s.get(name); jump(s, s.get(name.startsWith('c_') ? name : 'home'), 0.9); } };
}

/** Rates: the parcels on the scale follow the weight in the calculator. */
function rates(s) {
  const needle = s.get('needle');
  const loads = kept(s.all('p'));
  const plate = s.get('plate');
  const plateY = plate.position.y;
  const steps = [0, 3, 8, 15];
  const state = { kg: 0 };
  const weigh = (kg) => {
    s.go(state, { kg }, { stiffness: 70, damping: 7 });
    loads.forEach((l, i) => {
      const on = kg > steps[i];
      if (on === l.on) return;
      l.on = on;
      if (on) { s.go(l.o.scale, { x: 1, y: 1, z: 1 }, { type: 'tween', duration: 0.05 }); l.o.position.y = l.at.y + 4.5; s.go(l.o.position, { y: l.at.y }, { type: 'spring', stiffness: 170, damping: 26, delay: i * 0.12 }); } else s.go(l.o.scale, { x: 0.001, y: 0.001, z: 0.001 }, { type: 'tween', duration: 0.2 });
    });
    s.go(plate.position, { y: [plateY, plateY - 0.07, plateY] }, { type: 'tween', duration: 0.5, delay: 0.3 });
  };
  loads.forEach((l) => { l.on = true; });
  state.kg = 12.5;
  const show = [18, 2, 6, 11];
  let n = 0;
  s.repeat(async () => { await s.wait(2.6); weigh(show[n % show.length]); n += 1; });
  s.tick((t, dt, gone) => {
    needle.rotation.z = -((-135 + 270 * min(1, max(0, state.kg / 25))) * PI) / 180;
    s.view.yaw = sin(t * 0.3) * 0.12 + gone * 0.4;
  });
  return { tap: () => { weigh(show[n % show.length]); n += 1; } };
}

/** Booking: the box packs itself as the form fills up. */
function book(s) {
  // Hinge, how far each flap was drawn open, and which way it folds.
  const flaps = { flapE: ['z', 8, 1], flapW: ['z', 14, -1], flapN: ['x', 58, 1], flapS: ['x', -14, -1] };
  // The two that close last lie on top of the others.
  for (const k of ['flapN', 'flapS']) s.get(k).position.y += 0.025;
  const things = kept(s.all('i'));
  const tape = s.get('tape');
  tape.scale.setScalar(0.001);
  const shut = { flapE: 0, flapW: 0, flapN: 0, flapS: 0 };
  const inside = [V(-0.75, 0.75, 0), V(0.75, 0.6, -0.1), V(0.1, 0.75, 0.55)];
  let level = 0;
  let busy = Promise.resolve();
  // Seven steps: three things go in, four flaps close; the last one brings the tape.
  const to = (want) => {
    busy = busy.then(async () => {
      while (level < want) {
        if (level < 3) await s.hop(things[level].o, inside[level], 0.9, 0.55);
        else { const k = Object.keys(shut)[level - 3]; shut[k] = 1; const [axis, open, side] = flaps[k]; await s.go(s.get(k).rotation, { [axis]: (side * (180 - open) * PI) / 180 }, { stiffness: 150, damping: 14 }); }
        level += 1;
        if (level === 7) { tape.scale.setScalar(1); s.go(tape.scale, { z: [0.02, 1] }, { type: 'tween', duration: 0.35 }); }
      }
      while (level > want) {
        level -= 1;
        if (level === 6) tape.scale.setScalar(0.001);
        if (level < 3) await s.hop(things[level].o, things[level].at, 0.5, 0.4);
        else { const k = Object.keys(shut)[level - 3]; await s.go(s.get(k).rotation, { [flaps[k][0]]: 0 }, { stiffness: 190, damping: 13 }); }
      }
    });
    return busy;
  };
  let mine = false;
  s.end(onBox((n) => { mine = n > 0; to(Math.round(n * 7)); }));
  s.repeat(async () => {
    await s.wait(1.6);
    if (mine) return;
    await to(7);
    await s.wait(1.8);
    if (!mine) await to(0);
  });
  s.tick((t, dt, gone) => {
    things.forEach((k, i) => { if (level <= i && k.o.position.y > 2) k.o.rotation.y = sin(t * 0.9 + i) * 0.35; });
    s.view.yaw = sin(t * 0.3) * 0.14 + gone * 0.5;
  });
  return { tap: () => { mine = false; to(level === 7 ? 0 : 7); } };
}

/** Contact: a word at the support desk, and a phone that rings. */
function contact(s) {
  const talk = kept(s.all('b'));
  const phone = s.get('phone');
  const ear = s.get('handset');
  const y = ear.position.y;
  const ring = async () => {
    for (let i = 0; i < 2; i += 1) {
      s.go(ear.position, { y: [y, y + 0.32, y] }, { type: 'tween', duration: 0.5 });
      await s.go(phone.rotation, { z: [0, 0.09, -0.09, 0.09, -0.09, 0.05, 0] }, { type: 'tween', duration: 0.55 });
      ear.position.y = y;
      await s.wait(0.2);
    }
  };
  s.repeat(async () => {
    await s.wait(1.2);
    await Promise.all(talk.map((b) => s.go(b.o.scale, { x: 0.001, y: 0.001, z: 0.001 }, { type: 'tween', duration: 0.2 })));
    for (const [i, b] of talk.entries()) {
      if (i === 2) await ring();
      await s.go(b.o.scale, { x: 1, y: 1, z: 1 }, { stiffness: 320, damping: 15 });
      await s.wait(0.7);
    }
    await s.wait(1.6);
  });
  s.tick((t, dt, gone) => {
    talk.forEach((b, i) => { b.o.position.y = b.at.y + sin(t * 1.7 + i * 1.4) * 0.07; });
    s.view.yaw = sin(t * 0.26) * 0.1 - gone * 0.35;
  });
  return { tap: ring };
}

/** Online shops: more orders every day, until the van comes. */
function online(s) {
  const van = s.get('van');
  const loads = kept(s.all('p'));
  const at = van.position.x;
  s.shadow(van, 5.2, 2.7);
  s.repeat(async () => {
    await s.wait(2);
    for (const l of [...loads].reverse()) {
      s.hop(l.o, V(van.position.x + 0.6, 1.5, van.position.z), 1.8, 0.6).then(() => { l.o.scale.setScalar(0.001); s.go(van.position, { y: [0, -0.05, 0] }, { type: 'tween', duration: 0.16 }); });
      await s.wait(0.24);
    }
    await s.wait(0.7);
    await s.go(van.position, { x: at + 24 }, { type: 'tween', duration: 2.6, ease: [0.5, 0, 0.9, 0.6] });
    van.position.x = at - 14;
    for (const l of loads) {
      l.o.position.set(l.at.x, l.at.y + 3.5, l.at.z);
      l.o.scale.setScalar(1);
      s.go(l.o.position, { y: l.at.y }, { stiffness: 210, damping: 29 });
      await s.wait(0.22);
    }
    await s.go(van.position, { x: at }, { type: 'tween', duration: 2, ease: [0.1, 0.5, 0.3, 1] });
  });
  s.tick((t, dt, gone) => { s.view.yaw = sin(t * 0.22) * 0.08 + gone * 0.3; });
  return { tap: (name) => { if (/^p\d/.test(name)) jump(s, s.get(name), 1.2); else jump(s, van, 0.5); } };
}

/** Page not found: a lost parcel, looking for its way. */
function lost(s) {
  const p = s.get('parcel');
  const at = p.position.clone();
  let step = 0;
  s.repeat(async () => {
    step += 1;
    const a = step * 1.15;
    const to = V(at.x + 1.4 + cos(a + 2.5) * 2.4, at.y, at.z - 0.6 + sin(a + 2.5) * 1.3);
    s.go(p.rotation, { y: Math.atan2(to.x - p.position.x, to.z - p.position.z) }, { stiffness: 140, damping: 14 });
    await s.hop(p, to, 0.7, 0.5);
    s.go(p.scale, { y: [1, 0.86, 1] }, { type: 'tween', duration: 0.25 });
    await s.wait(step % 4 ? 0.25 : 1.4);
  });
  s.tick((t) => { s.view.yaw = sin(t * 0.25) * 0.1; });
  return { tap: () => s.go(p.rotation, { y: p.rotation.y + PI * 2 }, { stiffness: 90, damping: 13 }) };
}

export const acts = {
  services, 'same-day-delivery': sameDay, 'ecommerce-fulfillment': ecommerce, 'door-to-door-pickup': pickup,
  'intra-valley-transport': valley, coverage, rates, book, contact, 'online-business-delivery': online, lost,
};
