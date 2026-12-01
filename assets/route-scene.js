import * as THREE from 'three';

const canvas = document.querySelector('#route-scene');
const stage = document.querySelector('.journey-page');
const status = document.querySelector('#scene-status');
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

if (canvas && stage) {
    let webglContext = null;
    try {
        webglContext = canvas.getContext('webgl2', {alpha: true, antialias: true, powerPreference: 'low-power'})
            || canvas.getContext('webgl', {alpha: true, antialias: true, powerPreference: 'low-power'});
    } catch (_) {
        // Keep the static SVG fallback silent when WebGL is unavailable.
    }

    if (!webglContext) {
        canvas.remove();
    } else {
        try {
            const renderer = new THREE.WebGLRenderer({canvas, context: webglContext, alpha: true, antialias: true, powerPreference: 'low-power'});
            renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
            renderer.outputColorSpace = THREE.SRGBColorSpace;
            const scene = new THREE.Scene();
            scene.fog = new THREE.FogExp2(0x071f20, 0.026);
            const camera = new THREE.PerspectiveCamera(42, 1, 0.1, 110);
            const jade = new THREE.Color(0x8de3b8);
            const gold = new THREE.Color(0xf0ba72);
            const cityPositions = [
                new THREE.Vector3(-0.5, 0, 13),
                new THREE.Vector3(0.5, 0, 4.5),
                new THREE.Vector3(-0.4, 0, -4.5),
                new THREE.Vector3(0.5, 0, -13),
            ];
            const heightAt = (x, z) => -1.4 + 0.75 * Math.sin(x * 0.34) * Math.cos(z * 0.45) + 0.34 * Math.sin(x * 0.9 + z * 0.8);
            const terrain = new THREE.PlaneGeometry(28, 42, 64, 100);
            terrain.rotateX(-Math.PI / 2);
            const terrainPosition = terrain.getAttribute('position');
            for (let i = 0; i < terrainPosition.count; i++) {
                const x = terrainPosition.getX(i);
                const z = terrainPosition.getZ(i);
                terrainPosition.setY(i, heightAt(x, z));
            }
            terrain.computeVertexNormals();
            scene.add(new THREE.Mesh(terrain, new THREE.MeshStandardMaterial({color: 0x0b3435, roughness: 0.95, metalness: 0.08, side: THREE.DoubleSide})));
            const grid = new THREE.LineSegments(new THREE.WireframeGeometry(terrain), new THREE.LineBasicMaterial({color: 0x235858, transparent: true, opacity: 0.23}));
            scene.add(grid);
            scene.add(new THREE.AmbientLight(0x7fc8b4, 1.7));
            const sun = new THREE.DirectionalLight(0xe2b879, 2.2);
            sun.position.set(-8, 14, 8);
            scene.add(sun);

            const curve = new THREE.CatmullRomCurve3(cityPositions.map((point) => new THREE.Vector3(point.x, 0.55, point.z)));
            const route = new THREE.Mesh(new THREE.TubeGeometry(curve, 180, 0.065, 8, false), new THREE.MeshBasicMaterial({color: jade}));
            scene.add(route);
            const routeGlow = new THREE.Mesh(new THREE.TubeGeometry(curve, 180, 0.18, 8, false), new THREE.MeshBasicMaterial({color: jade, transparent: true, opacity: 0.12, depthWrite: false}));
            scene.add(routeGlow);
            const markers = cityPositions.map((point, index) => {
                const group = new THREE.Group();
                group.position.copy(point);
                group.position.y = 0.57;
                const ring = new THREE.Mesh(new THREE.TorusGeometry(0.32, 0.018, 8, 48), new THREE.MeshBasicMaterial({color: index === 0 ? gold : jade, transparent: true, opacity: 0.78}));
                ring.rotation.x = Math.PI / 2;
                group.add(ring);
                const core = new THREE.Mesh(new THREE.SphereGeometry(0.13, 16, 12), new THREE.MeshBasicMaterial({color: index === 0 ? gold : jade}));
                group.add(core);
                const mast = new THREE.Mesh(new THREE.CylinderGeometry(0.012, 0.012, 1.6, 6), new THREE.MeshBasicMaterial({color: jade, transparent: true, opacity: 0.6}));
                mast.position.y = 0.9;
                group.add(mast);
                scene.add(group);
                return group;
            });
            const pulse = new THREE.Mesh(new THREE.SphereGeometry(0.19, 20, 12), new THREE.MeshBasicMaterial({color: gold}));
            scene.add(pulse);
            const dustPositions = new Float32Array(420 * 3);
            for (let i = 0; i < 420; i++) {
                dustPositions[3 * i] = (Math.random() - 0.5) * 34;
                dustPositions[3 * i + 1] = Math.random() * 8 + 0.7;
                dustPositions[3 * i + 2] = (Math.random() - 0.5) * 48;
            }
            const dustGeometry = new THREE.BufferGeometry();
            dustGeometry.setAttribute('position', new THREE.BufferAttribute(dustPositions, 3));
            scene.add(new THREE.Points(dustGeometry, new THREE.PointsMaterial({color: 0xc4eed7, size: 0.035, transparent: true, opacity: 0.5, sizeAttenuation: true})));

            let targetProgress = 0;
            let displayedProgress = 0;
            let needsFrame = true;
            let raf = 0;
            let visible = true;
            const chapters = [...document.querySelectorAll('[data-city-index]')];
            const updateScroll = () => {
                const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
                targetProgress = Math.min(3, Math.max(0, window.scrollY / max * 3));
                const activeIndex = Math.round(targetProgress);
                chapters.forEach((chapter) => chapter.classList.toggle('is-active', Number(chapter.dataset.cityIndex) === activeIndex));
                if (status) status.textContent = ['Agadir', 'Essaouira', 'Marrakech', 'Casablanca'][activeIndex];
                needsFrame = true;
                start();
            };
            const resize = () => {
                const width = window.innerWidth;
                const height = window.innerHeight;
                renderer.setSize(width, height, false);
                camera.aspect = width / height;
                camera.updateProjectionMatrix();
                needsFrame = true;
                start();
            };
            const render = () => {
                raf = 0;
                if (!visible || document.hidden) return;
                const previous = displayedProgress;
                displayedProgress = reducedMotion.matches ? targetProgress : THREE.MathUtils.lerp(displayedProgress, targetProgress, 0.06);
                const index = Math.min(2, Math.floor(displayedProgress));
                const fraction = displayedProgress - index;
                const focus = cityPositions[index].clone().lerp(cityPositions[index + 1], fraction);
                const mobile = window.innerWidth < 700;
                camera.position.set(focus.x + (mobile ? 0.4 : 1.5), mobile ? 10.5 : 9.2, focus.z + (mobile ? 14 : 12));
                camera.lookAt(focus.x - (mobile ? 1.1 : 2.2), 0, focus.z);
                pulse.position.copy(curve.getPoint(displayedProgress / 3));
                pulse.scale.setScalar(reducedMotion.matches ? 1 : 1 + Math.sin(performance.now() * 0.004) * 0.17);
                markers.forEach((marker, markerIndex) => marker.scale.setScalar(markerIndex === Math.round(displayedProgress) ? 1.25 : 1));
                renderer.render(scene, camera);
                if (!reducedMotion.matches && (Math.abs(displayedProgress - targetProgress) > 0.002 || Math.abs(previous - displayedProgress) > 0.002)) {
                    needsFrame = true;
                    start();
                }
            };
            const start = () => {
                if (visible && !document.hidden && needsFrame && !raf) {
                    needsFrame = false;
                    raf = requestAnimationFrame(render);
                }
            };
            window.addEventListener('scroll', updateScroll, {passive: true});
            window.addEventListener('resize', resize, {passive: true});
            document.addEventListener('visibilitychange', start);
            reducedMotion.addEventListener('change', start);
            const observer = new IntersectionObserver(([entry]) => {
                visible = entry.isIntersecting;
                if (visible) start();
            });
            observer.observe(stage);
            resize();
            updateScroll();
            stage.classList.add('scene-ready');
        } catch (_) {
            canvas.remove();
        }
    }
}
