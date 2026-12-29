// Moteur de la scène : rendu, caméra « jeu vidéo », sélection et animations.
import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { EffectComposer } from 'three/addons/postprocessing/EffectComposer.js';
import { RenderPass } from 'three/addons/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/addons/postprocessing/UnrealBloomPass.js';
import { OutputPass } from 'three/addons/postprocessing/OutputPass.js';
import { createMaterials, diningTable } from './furniture.js';
import { buildRoom } from './room.js';
import * as tex from './textures.js';

const STATUS_COLORS = { free: '#63e6a1', reserved: '#ff5a54', small: '#8a8580', unknown: '#d9b878' };
const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2);
const BOUNDS = { min: new THREE.Vector3(-10.3, 0, -7.3), max: new THREE.Vector3(13.4, 2.2, 7.3) };

export class RestaurantScene {
    constructor(container, { tables, onSelect, onHover }) {
        this.container = container;
        this.onSelect = onSelect;
        this.onHover = onHover;
        this.reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio, 1.6));
        renderer.shadowMap.enabled = true;
        renderer.shadowMap.type = THREE.PCFShadowMap;
        renderer.shadowMap.autoUpdate = false; // le décor ne bouge pas : ombres calculées à la demande
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.toneMappingExposure = 0.95;
        this.renderer = renderer;
        container.appendChild(renderer.domElement);

        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color('#0b0909');
        const pmrem = new THREE.PMREMGenerator(renderer);
        this.environment = pmrem.fromScene(new RoomEnvironment(), 0.04);
        this.scene.environment = this.environment.texture;
        this.scene.environmentIntensity = 0.32;
        pmrem.dispose();

        this.camera = new THREE.PerspectiveCamera(32, 1, 0.1, 250);
        this.addLights();

        this.materials = createMaterials();
        this.room = buildRoom(this.materials);
        this.scene.add(this.room.group);
        this.tables = new Map();
        for (const data of tables) this.addTable(data);

        const target = new THREE.WebGLRenderTarget(1, 1, { type: THREE.HalfFloatType, samples: 4 });
        this.composer = new EffectComposer(renderer, target);
        this.composer.addPass(new RenderPass(this.scene, this.camera));
        this.composer.addPass(new UnrealBloomPass(new THREE.Vector2(512, 512), 0.22, 0.35, 1.25));
        this.composer.addPass(new OutputPass());

        this.view = { target: new THREE.Vector3(1.55, 0, 0), radius: 40, theta: 0, phi: 0.62, ox: 0, oy: 0 };
        this.inset = { right: 0, bottom: 0, top: 0 };
        this.focused = null;
        this.hovered = null;
        this.tween = null;
        this.bursts = [];
        this.raycaster = new THREE.Raycaster();
        this.pointers = new Map();
        this.bindEvents();

        this.resizeObserver = new ResizeObserver(() => this.resize());
        this.resizeObserver.observe(container);
        this.resize();

        // Petit travelling d'introduction.
        const home = this.overviewView();
        Object.assign(this.view, { radius: home.radius * 1.5, theta: home.theta - 0.7, phi: 0.95 });
        this.view.target.copy(home.target);
        this.flyTo(home, 2.6);

        this.startTime = performance.now();
        renderer.setAnimationLoop(() => this.tick());
    }

    addLights() {
        this.scene.add(new THREE.HemisphereLight('#aab6e0', '#3a2012', 0.75));
        const key = new THREE.DirectionalLight('#ffd9ad', 1.7);
        key.position.set(-5, 16, 7);
        key.castShadow = true;
        key.shadow.mapSize.set(2048, 2048);
        key.shadow.bias = -0.0004;
        key.shadow.normalBias = 0.025;
        key.shadow.radius = 3;
        Object.assign(key.shadow.camera, { left: -16, right: 16, top: 12, bottom: -12, near: 1, far: 45 });
        this.scene.add(key);
        for (const [x, y, z, color, power] of [
            [-4, 2.8, -2.5, '#ffb368', 9], [2.5, 2.8, -2.5, '#ffb368', 9], [-2.5, 2.8, 3, '#ffb368', 8],
            [3.5, 2.8, 3, '#ffb368', 8], [-8, 2.3, -0.8, '#ff9d4d', 6], [10.5, 2.4, 0, '#ffc37d', 11],
        ]) {
            const light = new THREE.PointLight(color, power, 11, 2);
            light.position.set(x, y, z);
            this.scene.add(light);
        }
    }

    addTable(data) {
        const built = diningTable(this.materials, data);
        const { root, reach } = built;
        root.position.set(data.x, 0, data.z);

        const ring = new THREE.Mesh(
            new THREE.RingGeometry(reach + 0.13, reach + 0.21, 72),
            new THREE.MeshBasicMaterial({ color: STATUS_COLORS.unknown, transparent: true, opacity: 0.8, depthWrite: false }),
        );
        ring.rotation.x = -Math.PI / 2;
        ring.position.y = 0.035;

        const label = new THREE.Sprite(new THREE.SpriteMaterial({
            map: tex.label(`T${data.id}`, `${data.seats} places`), depthTest: false, transparent: true, toneMapped: false, sizeAttenuation: false,
        }));
        label.position.y = 1.7;
        label.scale.set(0.034, 0.0149, 1); // taille constante à l’écran
        label.renderOrder = 5;

        const reserved = new THREE.Sprite(new THREE.SpriteMaterial({
            map: tex.label('Réservé', '• • •'), transparent: true, toneMapped: false,
        }));
        reserved.position.y = 1.2;
        reserved.scale.set(0.86, 0.376, 1);
        reserved.visible = false;

        const hit = new THREE.Mesh(new THREE.CylinderGeometry(reach + 0.15, reach + 0.15, 1.2, 16), new THREE.MeshBasicMaterial());
        hit.position.y = 0.6;
        hit.visible = false;
        hit.userData.tableId = data.id;

        root.add(ring, label, reserved, hit);
        this.scene.add(root);
        this.tables.set(data.id, { ...built, data, ring, label, reserved, hit, status: 'unknown', party: 0 });
    }

    /* ---------- API publique ---------- */

    setStatuses(statuses) {
        for (const [id, table] of this.tables) {
            table.status = statuses.get(id) ?? 'unknown';
            table.ring.material.color.set(STATUS_COLORS[table.status]);
            table.reserved.visible = table.status === 'reserved';
        }
    }

    focus(id) {
        const table = this.tables.get(id);
        if (!table) return;
        if (this.focused === null) this.saved = { theta: this.view.theta };
        this.focused = id;
        const radius = 3.9 + table.reach * 2.1;
        const aspect = this.camera.aspect;
        this.flyTo({
            target: new THREE.Vector3(table.data.x, 0.7, table.data.z),
            radius: aspect < 1 ? radius * 1.35 : radius,
            theta: table.data.x > 7.5 ? -0.55 : table.data.x < -3 ? 0.45 : -0.35,
            phi: 0.82,
            ...this.offsets(true),
        }, 1.7, true);
    }

    overview() {
        if (this.focused === null && !this.tween) return this.flyTo(this.overviewView(), 1);
        this.focused = null;
        this.flyTo(this.overviewView(), 1.4);
    }

    /** Tire les chaises correspondant au nombre de convives. */
    setParty(id, guests) {
        for (const [tableId, table] of this.tables) table.party = tableId === id ? guests : 0;
    }

    /** Marges occupées par l'interface, pour recentrer la table visible. */
    setInset(inset) {
        this.inset = { right: 0, bottom: 0, top: 0, ...inset };
        if (this.tween) Object.assign(this.tween.to, this.offsets(this.focused !== null));
        else if (this.focused !== null) this.flyTo({ ...this.view, target: this.view.target.clone(), ...this.offsets(true) }, 0.5);
        else this.flyTo(this.overviewView(), 0.6);
    }

    celebrate(id) {
        const table = this.tables.get(id);
        if (!table) return;
        const count = 260;
        const positions = new Float32Array(count * 3);
        const velocities = [];
        for (let i = 0; i < count; i++) {
            positions.set([table.data.x, 1.1, table.data.z], i * 3);
            const a = Math.random() * Math.PI * 2;
            const s = 0.3 + Math.random() * 1.2;
            velocities.push([Math.cos(a) * s, 1.5 + Math.random() * 2.6, Math.sin(a) * s]);
        }
        const geometry = new THREE.BufferGeometry();
        geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
        const points = new THREE.Points(geometry, new THREE.PointsMaterial({
            color: '#ffd27a', size: 0.07, transparent: true, blending: THREE.AdditiveBlending, depthWrite: false,
        }));
        points.frustumCulled = false;
        this.scene.add(points);
        this.bursts.push({ points, velocities, age: 0 });
    }

    destroy() {
        this.renderer.setAnimationLoop(null);
        this.resizeObserver.disconnect();
        this.abort.abort();
        this.scene.traverse((o) => {
            o.geometry?.dispose();
            for (const m of [o.material].flat()) {
                m?.map?.dispose();
                m?.dispose();
            }
        });
        this.environment.dispose();
        this.composer.dispose();
        this.renderer.dispose();
        this.renderer.forceContextLoss();
        this.renderer.domElement.remove();
    }

    /* ---------- Caméra ---------- */

    place(camera, view) {
        const sin = Math.sin(view.phi);
        camera.position.set(
            view.target.x + view.radius * sin * Math.sin(view.theta),
            view.target.y + view.radius * Math.cos(view.phi),
            view.target.z + view.radius * sin * Math.cos(view.theta),
        );
        camera.lookAt(view.target);
    }

    offsets(focused) {
        const { right, bottom, top } = this.inset;
        return { ox: focused ? right / 2 : 0, oy: focused ? (bottom - top) / 2 : -top / 2 };
    }

    /** Calcule la distance qui fait tenir toute la salle à l'écran. */
    overviewView() {
        const portrait = this.camera.aspect < 0.85;
        const view = {
            target: new THREE.Vector3(1.55, 0, portrait ? 0 : 0.3),
            theta: portrait ? Math.PI / 2 : 0,
            phi: portrait ? 0.5 : 0.66,
            radius: 30,
            ...this.offsets(false),
        };
        const probe = this.camera.clone();
        probe.clearViewOffset();
        const height = this.container.clientHeight || 1;
        const limitY = Math.max(0.5, 1 - (this.inset.top / height) * 1.6);
        const corner = new THREE.Vector3();
        let low = 8;
        let high = 140;
        for (let step = 0; step < 24; step++) {
            view.radius = (low + high) / 2;
            this.place(probe, view);
            probe.updateMatrixWorld();
            let fits = true;
            for (let i = 0; i < 8; i++) {
                corner.set(
                    i & 1 ? BOUNDS.max.x : BOUNDS.min.x,
                    i & 2 ? BOUNDS.max.y : BOUNDS.min.y,
                    i & 4 ? BOUNDS.max.z : BOUNDS.min.z,
                ).project(probe);
                if (Math.abs(corner.x) > 0.99 || Math.abs(corner.y) > limitY) fits = false;
            }
            if (fits) high = view.radius;
            else low = view.radius;
        }
        view.radius = high;
        this.homeRadius = high;
        return view;
    }

    flyTo(to, duration, arc = false) {
        const from = { ...this.view, target: this.view.target.clone() };
        let delta = (to.theta - from.theta) % (Math.PI * 2);
        if (delta > Math.PI) delta -= Math.PI * 2;
        if (delta < -Math.PI) delta += Math.PI * 2;
        this.tween = {
            from, to: { ...to, theta: from.theta + delta }, arc,
            duration: this.reducedMotion ? 0.01 : duration, elapsed: 0,
        };
    }

    stepTween(dt) {
        const tween = this.tween;
        if (!tween) return;
        tween.elapsed += dt;
        const linear = Math.min(1, tween.elapsed / tween.duration);
        const t = ease(linear);
        const { from, to } = tween;
        for (const key of ['radius', 'theta', 'phi', 'ox', 'oy']) this.view[key] = THREE.MathUtils.lerp(from[key], to[key], t);
        this.view.target.lerpVectors(from.target, to.target, t);
        if (tween.arc) this.view.phi -= Math.sin(linear * Math.PI) * 0.22; // survol en cloche
        if (linear === 1) this.tween = null;
    }

    resize() {
        const { clientWidth: width, clientHeight: height } = this.container;
        if (!width || !height) return;
        this.renderer.setSize(width, height);
        this.composer.setPixelRatio(this.renderer.getPixelRatio());
        this.composer.setSize(width, height);
        this.camera.aspect = width / height;
        this.camera.updateProjectionMatrix();
        this.renderer.shadowMap.needsUpdate = true;
        if (this.focused === null && this.homeRadius) {
            const home = this.overviewView();
            if (this.tween) this.tween.to = home;
            else Object.assign(this.view, home);
        }
    }

    /* ---------- Souris / tactile ---------- */

    pick(event) {
        const rect = this.renderer.domElement.getBoundingClientRect();
        const pointer = new THREE.Vector2(
            ((event.clientX - rect.left) / rect.width) * 2 - 1,
            -((event.clientY - rect.top) / rect.height) * 2 + 1,
        );
        this.raycaster.setFromCamera(pointer, this.camera);
        const hit = this.raycaster.intersectObjects([...this.tables.values()].map((t) => t.hit), false)[0];
        return hit ? hit.object.userData.tableId : null;
    }

    zoom(factor) {
        if (this.tween) return;
        const home = this.homeRadius ?? 35;
        this.view.radius = THREE.MathUtils.clamp(this.view.radius * factor, 5, home * 1.15);
    }

    bindEvents() {
        const element = this.renderer.domElement;
        this.abort = new AbortController();
        const options = { signal: this.abort.signal };
        let travel = 0;
        let pinch = 0;

        element.addEventListener('pointerdown', (e) => {
            element.setPointerCapture(e.pointerId);
            this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (this.pointers.size === 1) travel = 0;
            pinch = 0;
        }, options);

        element.addEventListener('pointermove', (e) => {
            const previous = this.pointers.get(e.pointerId);
            if (!previous) {
                if (e.pointerType === 'touch') return;
                const id = this.pick(e);
                this.hovered = id;
                element.style.cursor = id ? 'pointer' : 'grab';
                this.onHover?.(id, e.clientX, e.clientY);
                return;
            }
            const dx = e.clientX - previous.x;
            const dy = e.clientY - previous.y;
            this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            travel += Math.abs(dx) + Math.abs(dy);
            if (this.pointers.size === 2) {
                const [a, b] = [...this.pointers.values()];
                const distance = Math.hypot(a.x - b.x, a.y - b.y);
                if (pinch) this.zoom(pinch / distance);
                pinch = distance;
                travel += 20;
            } else if (travel > 6 && !this.tween) {
                element.style.cursor = 'grabbing';
                const base = this.camera.aspect < 0.85 && this.focused === null ? Math.PI / 2 : 0;
                this.view.theta = THREE.MathUtils.clamp(this.view.theta - dx * 0.004, base - 0.85, base + 0.85);
                this.view.phi = THREE.MathUtils.clamp(this.view.phi - dy * 0.003, 0.15, 1.08);
                this.onHover?.(null);
            }
        }, options);

        const release = (e) => {
            if (!this.pointers.delete(e.pointerId)) return;
            if (e.type === 'pointerup' && travel <= 6 && this.pointers.size === 0) {
                const id = this.pick(e);
                if (id !== null) this.onSelect?.(id);
            }
        };
        element.addEventListener('pointerup', release, options);
        element.addEventListener('pointercancel', release, options);
        element.addEventListener('pointerleave', () => { this.hovered = null; this.onHover?.(null); }, options);
        element.addEventListener('wheel', (e) => {
            e.preventDefault();
            this.zoom(Math.exp(e.deltaY * 0.001));
        }, { ...options, passive: false });
    }

    /* ---------- Boucle d'animation ---------- */

    tick() {
        const time = (performance.now() - this.startTime) / 1000;
        const elapsed = time - (this.lastTime ?? time);
        const dt = Math.min(0.05, elapsed);
        this.lastTime = time;

        this.stepTween(Math.min(0.25, elapsed)); // durée réelle, même à faible cadence
        this.place(this.camera, this.view);
        const { clientWidth: w, clientHeight: h } = this.container;
        this.camera.setViewOffset(w, h, this.view.ox, this.view.oy, w, h);

        if (!this.reducedMotion) this.room.update(time);

        for (const [id, table] of this.tables) {
            const focused = this.focused === id;
            const hovered = this.hovered === id && this.focused === null;
            const pulse = 1 + Math.sin(time * 3 + id) * 0.015;
            table.reserved.position.y = focused ? 1.75 : 1.2;
            table.ring.scale.setScalar(pulse * (hovered ? 1.09 : 1));
            table.ring.material.opacity = focused || hovered ? 1 : this.focused === null ? 0.72 : 0.25;
            table.label.visible = this.focused === null;
            const size = this.camera.aspect < 0.85 ? 0.028 : 0.036;
            table.label.scale.set(size * (hovered ? 1.2 : 1), size * 0.4375 * (hovered ? 1.2 : 1), 1);
            table.label.position.y += ((hovered ? 2.05 : 1.7) - table.label.position.y) * 0.15;
            const flicker = 0.9 + Math.sin(time * 11 + id * 3) * 0.06 + Math.sin(time * 23 + id) * 0.04;
            table.halo.scale.setScalar(0.45 * flicker);
            table.flame.scale.set(flicker, 2 * flicker, flicker);
            table.chairs.forEach((chair, index) => {
                const out = index < table.party ? 0.24 : 0;
                chair.userData.pull = THREE.MathUtils.lerp(chair.userData.pull ?? 0, out, 0.08);
                chair.position.copy(chair.userData.home).addScaledVector(chair.userData.out, chair.userData.pull);
            });
        }

        this.bursts = this.bursts.filter((burst) => {
            burst.age += dt;
            const position = burst.points.geometry.attributes.position;
            burst.velocities.forEach((v, i) => {
                v[1] -= 3.6 * dt;
                position.setXYZ(i, position.getX(i) + v[0] * dt, Math.max(0.05, position.getY(i) + v[1] * dt), position.getZ(i) + v[2] * dt);
            });
            position.needsUpdate = true;
            burst.points.material.opacity = Math.max(0, 1 - burst.age / 2.6);
            if (burst.age < 2.6) return true;
            this.scene.remove(burst.points);
            burst.points.geometry.dispose();
            burst.points.material.dispose();
            return false;
        });

        this.composer.render();
    }
}
