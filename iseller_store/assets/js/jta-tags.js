/* Etiquetas JTA con física (Matter.js) — héroe de portada.
   Cuelgan del borde superior del héroe, pegadas a la cabecera, y se
   superponen: la dorada va detrás de la blanca, medio oculta, sin
   colisionar entre ellas. */
(function () {
    'use strict';

    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
    var canHover = window.matchMedia('(hover: hover) and (pointer: fine)');
    var instances = [];

    // El orden importa: la primera se dibuja detrás.
    var SOURCES = [
        { texture: 'assets/img/tag_2.webp', push: -8 },
        { texture: 'assets/img/tag_1.webp', push: 8 }
    ];

    function loadImage(src) {
        return new Promise(function (resolve) {
            var img = new Image();
            img.onload = function () { resolve(img); };
            img.onerror = function () { resolve(null); };
            img.src = src;
        });
    }

    function init(stage) {
        if (!window.Matter) return null;

        var Engine = Matter.Engine,
            Render = Matter.Render,
            Runner = Matter.Runner,
            Bodies = Matter.Bodies,
            Body = Matter.Body,
            Composite = Matter.Composite,
            Constraint = Matter.Constraint;

        var w = stage.clientWidth;
        if (w < 120) return null;

        // El alto se fija antes de cargar las imágenes para que el héroe no
        // cambie de tamaño cuando arranca la física.
        var ropeGap = parseFloat(stage.getAttribute('data-tag-rope-gap')) || 0;
        var tagH = Math.round(Math.min(w * 0.72, 340));
        stage.style.height = (tagH + 70) + 'px';

        Promise.all(SOURCES.map(function (s) { return loadImage(s.texture); })).then(function (imgs) {
            if (imgs.some(function (i) { return !i || !i.naturalWidth; })) {
                stage.classList.add('is-static');
                return;
            }
            build(imgs);
        });

        var destroyed = false;

        function build(imgs) {
            if (destroyed) return;

            var h = stage.clientHeight;
            if (h < 120) return;

            var engine = Engine.create({ gravity: { y: 1.6 } });
            var render = Render.create({
                element: stage,
                engine: engine,
                options: {
                    width: w,
                    height: h,
                    wireframes: false,
                    background: 'transparent',
                    pixelRatio: Math.min(window.devicePixelRatio || 1, 2)
                }
            });

            var widths = imgs.map(function (img) { return tagH * (img.naturalWidth / img.naturalHeight); });

            // Por defecto van pegadas al borde derecho: la dorada (primera)
            // asoma apenas fuera del lienzo y la blanca (segunda) la tapa.
            // Con data-tag-center se centra el conjunto y se deja aire para
            // que el balanceo no choque con el borde del lienzo.
            var goldW = widths[0];
            var whiteW = widths[1];
            var overlap = whiteW * 0.2;
            var goldX, whiteX;

            if (stage.hasAttribute('data-tag-center')) {
                var pairWidth = overlap + whiteW / 2 + goldW / 2;
                var pairLeft = (w - pairWidth) / 2;
                whiteX = pairLeft + whiteW / 2;
                goldX = whiteX + overlap;
            } else {
                goldX = Math.round(w - goldW / 2);
                whiteX = Math.round(goldX - overlap);
            }

            var centers = [goldX, whiteX];
            var anchorTop = -10;

            var bodies = [];

            imgs.forEach(function (img, i) {
                var tw = Math.round(widths[i]);
                var th = tagH;
                var anchorX = centers[i];
                var anchorY = anchorTop;
                var cx = anchorX;
                var cy = anchorY + ropeGap + th / 2;

                var body = Bodies.rectangle(cx, cy, tw, th, {
                    // Las dos etiquetas se cruzan sin chocar (grupos distintos).
                    collisionFilter: { category: 0x0001, mask: 0x0002 },
                    frictionAir: 0.02,
                    chamfer: { radius: Math.min(14, tw * 0.12) },
                    render: {
                        sprite: {
                            texture: SOURCES[i].texture,
                            xScale: tw / img.naturalWidth,
                            yScale: th / img.naturalHeight
                        }
                    }
                });

                bodies.push(body);
                Composite.add(engine.world, body);

                // Cuelga de un solo punto: se mece como un colgante.
                Composite.add(engine.world, Constraint.create({
                    pointA: { x: anchorX, y: anchorY },
                    bodyB: body,
                    pointB: { x: 0, y: -th / 2 + 10 },
                    length: 10 + ropeGap,
                    stiffness: 0.9,
                    damping: 0.08,
                    render: { visible: false }
                }));

                // Entran cayendo desde detrás de la cabecera.
                Body.setPosition(body, { x: cx + SOURCES[i].push, y: cy - 70 });
            });

            if (canHover.matches) {
                var hovered = null;
                var pointer = { x: 0, y: 0 };

                render.canvas.addEventListener('mousemove', function (e) {
                    var r = render.canvas.getBoundingClientRect();
                    pointer.x = (e.clientX - r.left) * (w / r.width);
                    pointer.y = (e.clientY - r.top) * (h / r.height);
                    hovered = Matter.Query.point(bodies, pointer)[0] || null;
                });

                render.canvas.addEventListener('mouseleave', function () {
                    hovered = null;
                });

                // Al pasar el ratón, la etiqueta se aparta despacio; nunca se arrastra.
                Matter.Events.on(engine, 'afterUpdate', function () {
                    if (!hovered || Math.abs(hovered.velocity.x) > 1) return;
                    var dir = pointer.x < hovered.position.x ? 1 : -1;
                    Body.applyForce(hovered, hovered.position, {
                        x: dir * hovered.mass * 0.00025,
                        y: 0
                    });
                });
            }

            // Topes invisibles: si arrastran una etiqueta al borde, frena en
            // lugar de quedar cortada por el lienzo.
            var wall = {
                isStatic: true,
                collisionFilter: { category: 0x0002, mask: 0x0001 },
                render: { visible: false }
            };
            Composite.add(engine.world, [
                Bodies.rectangle(-12, h / 2, 24, h * 2, wall),
                Bodies.rectangle(w / 2, h + 12, w * 2, 24, wall)
            ]);

            // El vaivén se limita para que la etiqueta no salga del lienzo.
            Matter.Events.on(engine, 'afterUpdate', function () {
                var limit = 0.38;
                bodies.forEach(function (b) {
                    if (b.angle > limit) {
                        Body.setAngle(b, limit);
                        Body.setAngularVelocity(b, 0);
                    } else if (b.angle < -limit) {
                        Body.setAngle(b, -limit);
                        Body.setAngularVelocity(b, 0);
                    }
                });
            });

            if (ropeGap > 0) {
                Matter.Events.on(render, 'afterRender', function () {
                    var ctx = render.context;
                    ctx.save();
                    ctx.strokeStyle = 'rgba(139, 122, 103, .9)';
                    ctx.lineWidth = 2;
                    ctx.lineCap = 'round';
                    bodies.forEach(function (b, i) {
                        var half = tagH / 2;
                        var topX = b.position.x + Math.sin(b.angle) * half;
                        var topY = b.position.y - Math.cos(b.angle) * half;
                        ctx.beginPath();
                        ctx.moveTo(centers[i], anchorTop);
                        ctx.lineTo(topX, topY);
                        ctx.stroke();
                    });
                    ctx.restore();
                });
            }

            Render.run(render);
            var runner = Runner.create();
            Runner.run(runner, engine);

            stage.classList.add('is-live');
            stage.jtaPhysics = { engine: engine, render: render, bodies: bodies };

            destroy = function () {
                destroyed = true;
                stage.classList.remove('is-live');
                Render.stop(render);
                Runner.stop(runner);
                Composite.clear(engine.world, false);
                Engine.clear(engine);
                if (render.canvas && render.canvas.parentNode) {
                    render.canvas.parentNode.removeChild(render.canvas);
                }
                stage.jtaPhysics = null;
            };
        }

        var destroy = null;

        return function () {
            if (destroy) destroy();
            destroyed = true;
        };
    }

    function boot() {
        var stages = document.querySelectorAll('[data-jta-tags]');
        if (!stages.length) return;

        // Sin física (movimiento reducido o sin Matter) se muestran las imágenes fijas.
        if (reduce.matches || !window.Matter) {
            Array.prototype.forEach.call(stages, function (stage) {
                stage.classList.add('is-static');
            });
            return;
        }

        Array.prototype.forEach.call(stages, function (stage) {
            stage.classList.remove('is-static');
            var destroy = init(stage);
            if (destroy) instances.push({ stage: stage, destroy: destroy });
        });
    }

    function reset() {
        instances.forEach(function (i) { i.destroy(); });
        instances = [];
    }

    var timer;
    window.addEventListener('resize', function () {
        if (reduce.matches) return;
        clearTimeout(timer);
        timer = setTimeout(function () { reset(); boot(); }, 220);
    });

    reduce.addEventListener('change', function () {
        reset();
        if (!reduce.matches && window.Matter) boot();
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
