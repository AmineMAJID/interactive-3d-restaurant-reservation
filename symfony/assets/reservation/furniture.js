// Mobilier et objets 3D : matériaux PBR, tables dressées, chaises, plantes, personnel.
import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';
import * as tex from './textures.js';

const std = (options) => new THREE.MeshStandardMaterial(options);

export function createMaterials() {
    const linen = tex.linen();
    const wood = tex.darkWood();
    const additive = (map, opacity) => new THREE.MeshBasicMaterial({
        map, transparent: true, opacity, blending: THREE.AdditiveBlending, depthWrite: false,
    });
    const glowMap = tex.glow('255,190,110');
    return {
        wood: std({ map: wood, roughness: 0.45 }),
        lightWood: std({ map: wood, color: '#ffd9b0', roughness: 0.5 }),
        cloth: std({ color: '#cdc3b2', roughness: 0.95, bumpMap: linen, bumpScale: 0.6, side: THREE.DoubleSide }),
        napkin: std({ color: '#7d1f2b', roughness: 0.9, bumpMap: linen, bumpScale: 0.5 }),
        velvet: new THREE.MeshPhysicalMaterial({ color: '#1f4a41', roughness: 0.85, sheen: 1, sheenColor: '#6fae9c', sheenRoughness: 0.4 }),
        leather: std({ color: '#6b2a22', roughness: 0.5 }),
        brass: std({ color: '#c89b52', metalness: 1, roughness: 0.28 }),
        steel: std({ color: '#d5d7da', metalness: 1, roughness: 0.22 }),
        black: std({ color: '#15130f', metalness: 0.4, roughness: 0.45 }),
        porcelain: std({ color: '#e4dfd5', roughness: 0.25 }),
        glass: new THREE.MeshPhysicalMaterial({ color: '#ffffff', roughness: 0.04, transparent: true, opacity: 0.28, clearcoat: 1, depthWrite: false }),
        wine: std({ color: '#4d0714', roughness: 0.2 }),
        wax: std({ color: '#f4e6c8', roughness: 0.6, emissive: '#5a3a12' }),
        flame: std({ color: '#ffd27a', emissive: '#ffab3d', emissiveIntensity: 5 }),
        bulb: std({ color: '#ffe2b0', emissive: '#ffc070', emissiveIntensity: 3 }),
        leaf: std({ color: '#2f5d34', roughness: 0.75, side: THREE.DoubleSide }),
        leafLight: std({ color: '#4c7c3b', roughness: 0.75, side: THREE.DoubleSide }),
        terracotta: std({ color: '#9c5536', roughness: 0.85 }),
        flower: std({ color: '#d8455f', roughness: 0.7 }),
        skin: std({ color: '#c99273', roughness: 0.7 }),
        shirt: std({ color: '#f1eee8', roughness: 0.8 }),
        apron: std({ color: '#17161a', roughness: 0.8 }),
        hair: std({ color: '#24160f', roughness: 0.6 }),
        shadow: new THREE.MeshBasicMaterial({ map: tex.glow('0,0,0'), transparent: true, opacity: 0.55, depthWrite: false }),
        lightPool: additive(glowMap, 0.13),
        halo: additive(glowMap, 0.55),
    };
}

export function mesh(geometry, material, x = 0, y = 0, z = 0, cast = true) {
    const m = new THREE.Mesh(geometry, material);
    m.position.set(x, y, z);
    m.castShadow = cast;
    m.receiveShadow = true;
    return m;
}

export const box = (w, h, d, material, x, y, z, radius = 0) => mesh(
    radius ? new RoundedBoxGeometry(w, h, d, 2, radius) : new THREE.BoxGeometry(w, h, d),
    material, x, y, z,
);

export const cylinder = (rTop, rBottom, h, material, x, y, z, segments = 20) =>
    mesh(new THREE.CylinderGeometry(rTop, rBottom, h, segments), material, x, y, z);

const sphere = (r, material, x, y, z, segments = 14) =>
    mesh(new THREE.SphereGeometry(r, segments, Math.max(8, segments - 4)), material, x, y, z);

export function decal(width, depth, material, x, y, z) {
    const m = mesh(new THREE.PlaneGeometry(width, depth), material, x, y, z, false);
    m.rotation.x = -Math.PI / 2;
    m.receiveShadow = false;
    return m;
}

function lathe(points, material, x, y, z, segments = 24) {
    return mesh(new THREE.LatheGeometry(points.map(([a, b]) => new THREE.Vector2(a, b)), segments), material, x, y, z);
}

/** Fusionne les maillages par matériau : beaucoup moins d'appels de rendu. */
export function bake(group) {
    group.updateMatrixWorld(true);
    const inverse = group.matrixWorld.clone().invert();
    const buckets = new Map();
    const originals = [];
    group.traverse((o) => {
        if (!o.isMesh) return;
        const key = `${o.material.uuid}|${o.castShadow}|${o.receiveShadow}`;
        if (!buckets.has(key)) buckets.set(key, { material: o.material, cast: o.castShadow, receive: o.receiveShadow, list: [] });
        const geometry = o.geometry.index ? o.geometry.toNonIndexed() : o.geometry.clone();
        geometry.applyMatrix4(inverse.clone().multiply(o.matrixWorld));
        buckets.get(key).list.push(geometry);
        originals.push(o.geometry);
    });
    const result = new THREE.Group();
    result.position.copy(group.position);
    result.rotation.copy(group.rotation);
    for (const { material, cast, receive, list } of buckets.values()) {
        const m = new THREE.Mesh(mergeGeometries(list, false), material);
        m.castShadow = cast;
        m.receiveShadow = receive;
        result.add(m);
        list.forEach((g) => g.dispose());
    }
    originals.forEach((g) => g.dispose());
    return result;
}

export function chair(M, seatMaterial = M.velvet) {
    const g = new THREE.Group();
    for (const [x, z] of [[-0.2, -0.2], [0.2, -0.2], [-0.2, 0.2], [0.2, 0.2]]) {
        g.add(cylinder(0.028, 0.018, 0.46, M.wood, x, 0.23, z, 8));
    }
    g.add(box(0.52, 0.06, 0.5, M.wood, 0, 0.47, 0, 0.02));
    g.add(box(0.48, 0.09, 0.46, seatMaterial, 0, 0.53, 0, 0.04));
    for (const x of [-0.22, 0.22]) g.add(cylinder(0.022, 0.022, 0.55, M.wood, x, 0.76, 0.23, 8));
    // Dossier courbe (côté +z : la chaise regarde vers -z).
    for (let i = -3; i <= 3; i++) {
        const a = i * 0.182;
        const piece = box(0.084, 0.3, 0.05, seatMaterial, Math.sin(a) * 0.39, 0.92, -0.14 + Math.cos(a) * 0.39, 0.02);
        piece.rotation.y = a;
        g.add(piece);
        const rail = box(0.084, 0.035, 0.065, M.brass, Math.sin(a) * 0.39, 1.085, -0.14 + Math.cos(a) * 0.39);
        rail.rotation.y = a;
        g.add(rail);
    }
    return g;
}

function placeSetting(M) {
    const g = new THREE.Group();
    g.add(lathe([[0, 0], [0.11, 0.002], [0.165, 0.022], [0.17, 0.027], [0.11, 0.012], [0, 0.01]], M.porcelain, 0, 0, 0));
    g.add(lathe([[0.166, 0.024], [0.17, 0.029], [0.174, 0.024]], M.brass, 0, 0, 0));
    g.add(box(0.1, 0.022, 0.13, M.napkin, 0, 0.03, 0, 0.01));
    for (const x of [-0.215, 0.215]) {
        g.add(box(0.018, 0.008, 0.2, M.steel, x, 0.006, 0.02));
        g.add(box(x < 0 ? 0.038 : 0.026, 0.008, 0.07, M.steel, x, 0.006, -0.1));
    }
    const gx = 0.19;
    const gz = -0.21;
    g.add(lathe([[0, 0], [0.048, 0.002], [0.008, 0.01], [0.006, 0.1], [0.02, 0.112], [0.052, 0.15], [0.05, 0.2], [0.042, 0.23]], M.glass, gx, 0, gz, 16));
    g.add(cylinder(0.046, 0.028, 0.035, M.wine, gx, 0.14, gz, 14));
    return g;
}

function candle(M) {
    const g = new THREE.Group();
    g.add(cylinder(0.07, 0.085, 0.025, M.brass, 0, 0.012, 0));
    g.add(cylinder(0.012, 0.018, 0.13, M.brass, 0, 0.09, 0, 10));
    g.add(cylinder(0.026, 0.026, 0.11, M.wax, 0, 0.21, 0, 12));
    return g;
}

function bouquet(M) {
    const g = new THREE.Group();
    g.add(lathe([[0, 0], [0.05, 0.005], [0.065, 0.06], [0.028, 0.14], [0.038, 0.17]], M.porcelain, 0, 0, 0, 16));
    for (let i = 0; i < 9; i++) {
        const a = i * 2.4;
        const r = 0.025 + (i % 3) * 0.025;
        g.add(sphere(0.034, i % 3 === 0 ? M.leafLight : M.flower, Math.cos(a) * r, 0.2 + (i % 4) * 0.018, Math.sin(a) * r, 8));
    }
    return g;
}

/** Nappe ronde avec plis ondulés. */
function roundCloth(M, radius) {
    const segments = 96;
    const geometry = new THREE.CylinderGeometry(radius, radius + 0.08, 0.34, segments, 4, true);
    const position = geometry.attributes.position;
    for (let i = 0; i < position.count; i++) {
        const x = position.getX(i);
        const z = position.getZ(i);
        const depth = (0.17 - position.getY(i)) / 0.34;
        const angle = Math.atan2(z, x);
        const factor = 1 + Math.sin(angle * 14) * 0.045 * depth;
        position.setXYZ(i, x * factor, position.getY(i), z * factor);
    }
    geometry.computeVertexNormals();
    const g = new THREE.Group();
    g.add(mesh(geometry, M.cloth, 0, 0.6, 0));
    g.add(cylinder(radius, radius, 0.025, M.cloth, 0, 0.765, 0, segments));
    return g;
}

/** Positions des chaises et couverts autour d'une table. */
function seatLayout(shape, seats) {
    const list = [];
    if (shape === 'round') {
        const radius = seats <= 2 ? 0.58 : seats <= 4 ? 0.72 : 1.18;
        for (let i = 0; i < seats; i++) {
            const a = (i / seats) * Math.PI * 2 + (seats === 4 ? Math.PI / 4 : seats === 2 ? Math.PI / 2 : 0);
            list.push({ angle: a, x: Math.sin(a) * (radius + 0.28), z: Math.cos(a) * (radius + 0.28), px: Math.sin(a) * (radius - 0.23), pz: Math.cos(a) * (radius - 0.23) });
        }
        return { radius, list };
    }
    if (shape === 'square') {
        for (let i = 0; i < 4; i++) {
            const a = (i * Math.PI) / 2;
            list.push({ angle: a, x: Math.sin(a) * 0.95, z: Math.cos(a) * 0.95, px: Math.sin(a) * 0.43, pz: Math.cos(a) * 0.43 });
        }
        return { width: 1.35, depth: 1.35, list };
    }
    const perSide = seats / 2;
    const width = perSide * 0.85;
    for (let i = 0; i < perSide; i++) {
        const x = (i - (perSide - 1) / 2) * 0.8;
        list.push({ angle: 0, x, z: 0.87, px: x, pz: 0.32 });
        list.push({ angle: Math.PI, x, z: -0.87, px: x, pz: -0.32 });
    }
    return { width, depth: 1.15, list };
}

export function diningTable(M, { shape, seats }) {
    const layout = seatLayout(shape, seats);
    const fixed = new THREE.Group();
    fixed.add(cylinder(0.3, 0.36, 0.05, M.black, 0, 0.025, 0));
    fixed.add(cylinder(0.07, 0.09, 0.72, M.brass, 0, 0.4, 0));
    let topRadius;
    if (shape === 'round') {
        topRadius = layout.radius;
        fixed.add(roundCloth(M, layout.radius));
    } else {
        topRadius = Math.max(layout.width, layout.depth) / 2;
        fixed.add(box(layout.width, 0.07, layout.depth, M.wood, 0, 0.74, 0, 0.025));
        const runner = shape === 'rect';
        fixed.add(box(runner ? layout.width + 0.02 : 0.95, 0.012, runner ? 0.34 : 0.95, M.cloth, 0, 0.782, 0));
    }
    for (const s of layout.list) {
        const setting = placeSetting(M);
        setting.position.set(s.px, 0.788, s.pz);
        setting.rotation.y = s.angle;
        fixed.add(setting);
    }
    const light = candle(M);
    light.position.set(seats > 2 ? 0.1 : 0.02, 0.785, seats > 2 ? 0.02 : 0);
    fixed.add(light);
    const flowers = bouquet(M);
    flowers.position.set(seats > 2 ? -0.14 : -0.17, 0.785, seats > 2 ? -0.06 : 0.05);
    if (seats > 2) fixed.add(flowers);
    fixed.add(decal(topRadius * 3.6, topRadius * 3.6, M.shadow, 0, 0.022, 0));

    const root = new THREE.Group();
    root.add(bake(fixed));

    const chairs = layout.list.map((s) => {
        const c = bake(chair(M));
        c.position.set(s.x, 0, s.z);
        c.rotation.y = s.angle;
        c.userData = { home: c.position.clone(), out: new THREE.Vector3(Math.sin(s.angle), 0, Math.cos(s.angle)) };
        root.add(c);
        return c;
    });

    const flame = mesh(new THREE.SphereGeometry(0.02, 8, 8), M.flame, light.position.x, 1.075, light.position.z, false);
    flame.scale.y = 2;
    const halo = new THREE.Sprite(new THREE.SpriteMaterial({
        map: M.halo.map, blending: THREE.AdditiveBlending, transparent: true, opacity: 0.5, depthWrite: false,
    }));
    halo.position.copy(flame.position);
    halo.scale.setScalar(0.45);
    root.add(flame, halo);

    const reach = shape === 'rect' ? layout.width / 2 + 0.5 : topRadius + (shape === 'square' ? 0.6 : 0.55);
    return { root, chairs, flame, halo, reach };
}

export function plant(M, scale = 1) {
    const g = new THREE.Group();
    g.add(cylinder(0.3, 0.22, 0.55, M.terracotta, 0, 0.28, 0));
    for (let i = 0; i < 46; i++) {
        const a = i * 2.39996;
        const t = i / 46;
        const leaf = sphere(0.19, i % 3 ? M.leaf : M.leafLight, Math.cos(a) * (0.42 - t * 0.28), 0.65 + t * 0.95, Math.sin(a) * (0.42 - t * 0.28), 8);
        leaf.scale.set(1.35, 0.16, 0.65);
        leaf.rotation.set(Math.sin(a) * 0.6, -a, 0.45);
        g.add(leaf);
    }
    g.add(decal(1.4, 1.4, M.shadow, 0, 0.02, 0));
    g.scale.setScalar(scale);
    return g;
}

export function person(M, { tray = false } = {}) {
    const g = new THREE.Group();
    const legs = [-0.09, 0.09].map((x) => {
        const leg = new THREE.Group();
        leg.position.set(x, 0.82, 0);
        leg.add(cylinder(0.075, 0.06, 0.8, M.apron, 0, -0.4, 0, 10), box(0.13, 0.07, 0.24, M.black, 0, -0.79, 0.05, 0.02));
        g.add(leg);
        return leg;
    });
    g.add(mesh(new THREE.CapsuleGeometry(0.19, 0.4, 6, 14), M.shirt, 0, 1.15, 0));
    g.add(box(0.34, 0.5, 0.05, M.apron, 0, 0.9, 0.18, 0.02));
    g.add(box(0.1, 0.05, 0.04, M.napkin, 0, 1.43, 0.17, 0.01));
    g.add(sphere(0.15, M.skin, 0, 1.66, 0, 18));
    const hair = sphere(0.158, M.hair, 0, 1.7, -0.025, 18);
    hair.scale.set(1, 0.85, 1);
    g.add(hair);
    for (const x of [-0.25, 0.25]) {
        const raised = tray && x > 0;
        const arm = cylinder(0.05, 0.04, 0.55, M.shirt, x, raised ? 1.2 : 1.08, raised ? 0.14 : 0, 10);
        arm.rotation.x = raised ? -1.1 : 0;
        g.add(arm);
    }
    if (tray) {
        g.add(cylinder(0.24, 0.24, 0.02, M.steel, 0.25, 1.32, 0.42, 24));
        g.add(cylinder(0.05, 0.035, 0.14, M.glass, 0.19, 1.4, 0.4, 12));
        g.add(cylinder(0.04, 0.05, 0.22, M.wine, 0.33, 1.44, 0.46, 12));
    }
    const shadow = decal(0.9, 0.9, M.shadow, 0, 0.03, 0);
    g.add(shadow);
    g.userData.legs = legs;
    return g;
}
