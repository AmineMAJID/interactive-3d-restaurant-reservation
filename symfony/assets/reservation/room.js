// La salle : sols, murs, fenêtres, bar, cave à vin, terrasse et décoration.
import * as THREE from 'three';
import * as tex from './textures.js';
import { mesh, box, cylinder, decal, bake, plant, person, chair } from './furniture.js';

const std = (options) => new THREE.MeshStandardMaterial(options);

export function buildRoom(M) {
    const room = new THREE.Group();
    const set = new THREE.Group(); // tout ce qui est immobile (fusionné à la fin)

    const floorWood = tex.woodFloor([3.5, 3]);
    const floor = std({ map: floorWood, roughness: 0.38, metalness: 0.05, bumpMap: floorWood, bumpScale: 0.4 });
    const stone = std({ map: tex.stoneTiles([2.5, 5]), roughness: 0.8 });
    const brickMat = std({ map: tex.brick([5, 1]), roughness: 0.9 });
    const sideBrick = std({ map: tex.brick([4, 0.5]), roughness: 0.9 });
    const wall = std({ map: tex.plaster('#263b36', [3, 1]), roughness: 0.9 });
    const marbleMat = std({ map: tex.marble(), roughness: 0.15, metalness: 0.05 });
    const sky = new THREE.MeshBasicMaterial({ map: tex.eveningSky() });
    const curtain = std({ color: '#6d1b29', roughness: 0.95 });

    // Sols
    set.add(box(17.5, 0.3, 14, floor, -1.25, -0.15, 0));
    set.add(box(6, 0.3, 14, stone, 10.5, -0.15, 0));

    // Tapis
    const rugRed = std({ map: tex.rug('#5c1a22', '#caa15f'), roughness: 1 });
    const rugBlue = std({ map: tex.rug('#1c2a42', '#b99a66'), roughness: 1 });
    set.add(decal(5, 4.4, rugRed, 2.7, 0.008, 3.4));
    set.add(decal(4.8, 3.2, rugBlue, -1.2, 0.008, -0.9));

    // Mur du fond en brique, avec grandes fenêtres
    set.add(box(17.8, 3.4, 0.3, brickMat, -1.35, 1.7, -7.15));
    set.add(box(17.9, 0.16, 0.45, M.wood, -1.35, 3.45, -7.12));
    set.add(box(17.5, 0.5, 0.08, M.wood, -1.25, 0.25, -6.96));
    for (const x of [-6.4, -2.2, 2.0, 5.8]) {
        set.add(mesh(new THREE.PlaneGeometry(2.2, 2.1), sky, x, 1.85, -6.98, false));
        for (const dx of [-1.13, 0, 1.13]) set.add(box(0.08, 2.2, 0.09, M.wood, x + dx, 1.85, -6.95));
        for (const dy of [-1.08, 0.35, 1.08]) set.add(box(2.34, 0.08, 0.1, M.wood, x, 1.85 + dy, -6.95));
        set.add(box(2.5, 0.09, 0.3, marbleMat, x, 0.74, -6.88));
        for (const side of [-1.38, 1.38]) {
            for (let k = 0; k < 3; k++) {
                set.add(cylinder(0.075, 0.11, 2.45, curtain, x + side + (k - 1) * 0.11, 1.75, -6.86, 10));
            }
        }
        set.add(cylinder(0.022, 0.022, 3.3, M.brass, x, 3.03, -6.83, 8).rotateZ(Math.PI / 2));
    }

    // Appliques entre les fenêtres
    for (const x of [-8.5, -4.3, -0.1, 3.9]) {
        set.add(box(0.14, 0.36, 0.07, M.brass, x, 2.15, -6.95));
        set.add(cylinder(0.1, 0.16, 0.2, M.bulb, x, 2.36, -6.82));
        const halo = mesh(new THREE.PlaneGeometry(2, 2.6), M.lightPool, x, 2.3, -6.96, false);
        halo.receiveShadow = false;
        set.add(halo);
        set.add(decal(2.6, 2.2, M.lightPool, x, 0.014, -6));
    }

    // Murs bas (vue « maison de poupée ») et entrée
    set.add(box(0.3, 1.5, 14.3, wall, -10.15, 0.75, 0));
    set.add(box(0.4, 0.08, 14.3, M.brass, -10.15, 1.52, 0));
    for (const [w, x] of [[9.4, -5.45], [6.1, 4.45]]) {
        set.add(box(w, 0.7, 0.3, wall, x, 0.35, 7.15));
        set.add(box(w, 0.07, 0.4, M.brass, x, 0.72, 7.15));
    }
    for (const x of [-0.75, 1.4]) {
        set.add(box(0.2, 1.5, 0.3, M.wood, x, 0.75, 7.15));
        set.add(cylinder(0.12, 0.12, 0.22, M.bulb, x, 1.62, 7.15));
    }
    set.add(decal(1.9, 1.1, rugRed, 0.32, 0.012, 6.4));

    // Verrière vers la terrasse (deux passages)
    for (const [z, d] of [[-5.6, 2.8], [1.4, 1.8], [6, 2]]) {
        set.add(box(0.22, 0.6, d, sideBrick, 7.5, 0.3, z));
        set.add(box(0.3, 0.07, d, M.wood, 7.5, 0.63, z));
        set.add(box(0.04, 0.7, d - 0.1, M.glass, 7.5, 1.02, z, 0));
        set.add(box(0.09, 0.06, d, M.black, 7.5, 1.39, z));
        for (const end of [-d / 2 + 0.05, d / 2 - 0.05]) set.add(box(0.1, 1.4, 0.1, M.black, 7.5, 0.7, z + end));
    }

    // Terrasse : garde-corps, haies, guirlandes
    set.add(box(6, 0.6, 0.45, M.terracotta, 10.5, 0.3, -6.9));
    set.add(box(0.45, 0.6, 14, M.terracotta, 13.3, 0.3, 0));
    for (let i = 0; i < 56; i++) {
        const along = i < 34;
        const x = along ? 13.3 : 7.8 + (i - 34) * 0.25;
        const z = along ? -6.7 + i * 0.41 : -6.9;
        const bush = mesh(new THREE.IcosahedronGeometry(0.27 + (i % 3) * 0.035, 1), i % 2 ? M.leaf : M.leafLight, x, 0.72, z);
        bush.rotation.set(i, i * 2, 0);
        set.add(bush);
    }
    for (const z of [-6.6, -2.4, 1.7, 6.4]) {
        set.add(cylinder(0.04, 0.05, 2.6, M.black, 13.05, 1.3, z, 10));
        for (let i = 0; i <= 14; i++) {
            const t = i / 14;
            const x = 13.05 - t * 5.4;
            const y = 2.6 - Math.sin(t * Math.PI) * 0.45;
            set.add(mesh(new THREE.SphereGeometry(0.035, 8, 6), M.bulb, x, y, z, false));
        }
    }
    for (const z of [-2.4, 1.6]) set.add(decal(5, 4, M.lightPool, 10.6, 0.016, z));

    // Bar à gauche
    set.add(box(0.8, 1.05, 7, M.wood, -8.45, 0.525, -0.8, 0.04));
    for (let i = 0; i < 12; i++) set.add(box(0.04, 0.82, 0.38, M.lightWood, -8.03, 0.5, -4 + i * 0.58, 0.015));
    set.add(box(1.05, 0.09, 7.3, marbleMat, -8.42, 1.1, -0.8, 0.02));
    set.add(cylinder(0.025, 0.025, 7, M.brass, -7.9, 0.2, -0.8, 10).rotateX(Math.PI / 2));
    set.add(decal(2.6, 8, M.lightPool, -7.5, 0.016, -0.8));
    for (let i = 0; i < 6; i++) {
        const z = -3.6 + i * 1.12;
        set.add(cylinder(0.25, 0.27, 0.04, M.black, -7.4, 0.02, z));
        set.add(cylinder(0.035, 0.035, 0.74, M.brass, -7.4, 0.39, z, 10));
        set.add(cylinder(0.23, 0.21, 0.11, M.leather, -7.4, 0.8, z, 24));
    }
    for (const z of [-3, -0.8, 1.4]) {
        set.add(cylinder(0.008, 0.008, 1, M.black, -8.4, 2.85, z, 6));
        set.add(cylinder(0.08, 0.26, 0.24, M.brass, -8.4, 2.3, z, 24));
        set.add(mesh(new THREE.SphereGeometry(0.09, 12, 10), M.bulb, -8.4, 2.18, z, false));
    }
    for (const z of [-2.2, 0.4]) {
        set.add(box(0.4, 0.34, 0.6, M.steel, -8.55, 1.32, z, 0.05));
        set.add(cylinder(0.05, 0.05, 0.12, M.black, -8.32, 1.3, z, 10));
    }

    // Étagères et bouteilles
    const bottles = ['#14361f', '#4a0d17', '#7a4a12', '#0f2440', '#c9c2a8'].map((color) => std({ color, roughness: 0.15, metalness: 0.2 }));
    set.add(box(0.1, 2.3, 6.6, M.wood, -9.93, 1.55, -0.8));
    [0.95, 1.55, 2.15].forEach((y, level) => {
        set.add(box(0.34, 0.05, 6.6, M.lightWood, -9.75, y, -0.8));
        for (let i = 0; i < 26; i++) {
            const material = bottles[(i * 3 + level) % bottles.length];
            const z = -3.9 + i * 0.25;
            set.add(cylinder(0.065, 0.065, 0.26, material, -9.75, y + 0.155, z, 10));
            set.add(cylinder(0.022, 0.05, 0.14, material, -9.75, y + 0.35, z, 8));
        }
    });

    // Cave à vin (avant gauche)
    set.add(box(0.7, 1.7, 2.2, M.wood, -9.6, 0.85, 4.9, 0.03));
    for (let row = 0; row < 5; row++) {
        for (let col = 0; col < 7; col++) {
            set.add(cylinder(0.09, 0.09, 0.1, bottles[(row + col) % 4], -9.22, 0.3 + row * 0.29, 4.05 + col * 0.29, 12).rotateZ(Math.PI / 2));
        }
    }
    for (const z of [4.2, 5.7]) {
        set.add(cylinder(0.3, 0.3, 0.6, M.lightWood, -8.5, 0.3, z, 20));
        for (const y of [0.1, 0.5]) set.add(cylinder(0.31, 0.31, 0.05, M.black, -8.5, y, z, 20));
    }

    // Plantes
    for (const [x, z, s] of [[-9.2, -6.2, 1.2], [6.5, -6.1, 1.15], [6.7, 6.1, 1.2], [-7.5, 6.2, 0.9], [-2.6, 6.3, 0.75], [8.4, 6.2, 1.1], [6.9, 1.5, 0.7]]) {
        const p = plant(M, s);
        p.position.set(x, 0, z);
        set.add(p);
    }

    // Piano à queue
    const piano = new THREE.Group();
    piano.add(box(1.6, 0.34, 1.1, M.black, 0, 0.82, 0, 0.14));
    piano.add(box(1.4, 0.04, 0.22, M.porcelain, 0, 0.88, 0.62));
    for (let i = 0; i < 20; i++) piano.add(box(0.032, 0.03, 0.13, M.black, -0.66 + i * 0.07, 0.91, 0.58));
    for (const [x, z] of [[-0.65, 0.4], [0.65, 0.4], [0, -0.4]]) piano.add(cylinder(0.06, 0.04, 0.66, M.black, x, 0.33, z, 10));
    piano.add(decal(2.6, 2, M.shadow, 0, 0.02, 0));
    piano.position.set(5.9, 0, 4.2);
    piano.rotation.y = -Math.PI / 2;
    set.add(piano);
    const stool = chair(M, M.leather);
    stool.position.set(4.95, 0, 5.9);
    stool.rotation.y = -0.7;
    set.add(stool);

    room.add(bake(set));

    // Personnages animés
    const waiter = person(M, { tray: true });
    const bartender = person(M);
    bartender.position.set(-9.15, 0, -0.5);
    bartender.rotation.y = Math.PI / 2;
    room.add(waiter, bartender);

    const route = new THREE.CatmullRomCurve3(
        [[-6.8, 1.4], [-3, 1.2], [0.6, 1.1], [5.7, 1.3], [6.2, -2.6], [2, -2.8], [-3.4, -2.8], [-7, -2.6]]
            .map(([x, z]) => new THREE.Vector3(x, 0, z)),
        true,
    );

    function update(time) {
        const t = (time * 0.022) % 1;
        const tangent = route.getTangentAt(t);
        waiter.position.copy(route.getPointAt(t));
        waiter.position.y = Math.abs(Math.sin(time * 6)) * 0.02;
        waiter.rotation.y = Math.atan2(tangent.x, tangent.z);
        waiter.userData.legs.forEach((leg, i) => { leg.rotation.x = Math.sin(time * 6 + i * Math.PI) * 0.4; });
        bartender.position.z = -0.5 + Math.sin(time * 0.25) * 2.2;
    }

    return { group: room, update };
}
