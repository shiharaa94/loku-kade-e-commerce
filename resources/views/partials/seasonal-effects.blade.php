@php
    $seasonalOverride = request()->query('season');
    $activeSeason = \App\Support\SeasonalTheme::resolve(null, is_string($seasonalOverride) ? $seasonalOverride : null);
    $seasonMeta = \App\Support\SeasonalTheme::meta($activeSeason);
@endphp

@if($activeSeason)
    <style>
        #seasonalEffectsCanvas {
            position: fixed;
            inset: 0;
            width: 100vw;
            height: 100vh;
            pointer-events: none;
            z-index: 9998;
            opacity: 0.48;
        }

        #seasonalEffectsCanvas.season-christmas {
            opacity: 0.85;
        }

        @if(!empty($seasonMeta['header_glow']))
        /* Subtle festive fairy-light accent along bottom edge of header for Christmas */
        #mainHeader::after {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            bottom: -1px;
            height: 3px;
            pointer-events: none;
            background-image:
                radial-gradient(circle, #ef4444 2px, transparent 2.5px),
                radial-gradient(circle, #22c55e 2px, transparent 2.5px),
                radial-gradient(circle, #f59e0b 2px, transparent 2.5px),
                radial-gradient(circle, #38bdf8 2px, transparent 2.5px);
            background-size: 96px 4px;
            background-position: 0 0, 24px 0, 48px 0, 72px 0;
            opacity: 0.52;
            animation: festiveGarlandTwinkle 2.8s ease-in-out infinite alternate;
        }

        @keyframes festiveGarlandTwinkle {
            0% { opacity: 0.32; filter: brightness(0.95); }
            100% { opacity: 0.62; filter: brightness(1.1); }
        }
        @endif

        @media (prefers-reduced-motion: reduce) {
            #seasonalEffectsCanvas {
                display: none !important;
            }
            #mainHeader::after {
                animation: none !important;
            }
        }
    </style>

    <canvas id="seasonalEffectsCanvas" class="season-{{ $activeSeason }}" aria-hidden="true"></canvas>

    <script>
        (function initSeasonalEffects() {
            const season = @json($activeSeason);
            const canvas = document.getElementById('seasonalEffectsCanvas');
            if (!canvas || !season) return;

            if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }

            const ctx = canvas.getContext('2d');
            if (!ctx) return;

            let width = 0;
            let height = 0;
            let dpr = 1;
            let particles = [];
            let rafId = null;
            let lastTime = 0;

            function resizeCanvas() {
                dpr = Math.min(window.devicePixelRatio || 1, 2);
                width = window.innerWidth;
                height = window.innerHeight;
                canvas.width = Math.floor(width * dpr);
                canvas.height = Math.floor(height * dpr);
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            }

            function rand(min, max) {
                return min + Math.random() * (max - min);
            }

            function getParticleCount() {
                const isMobile = width < 768;
                switch (season) {
                    case 'christmas':   return isMobile ? 34 : 62;
                    case 'newyear':     return isMobile ? 28 : 52;
                    case 'valentine':   return isMobile ? 20 : 36;
                    case 'avurudu':     return isMobile ? 24 : 44;
                    case 'vesak':       return isMobile ? 16 : 30;
                    case 'blackfriday': return isMobile ? 24 : 45;
                    default:            return 0;
                }
            }

            function createParticle(randomY = false) {
                const base = {
                    x: rand(0, width),
                    y: randomY ? rand(0, height) : (season === 'vesak' ? height + rand(15, 80) : -rand(10, 60)),
                    phase: rand(0, Math.PI * 2),
                    swaySpeed: rand(0.6, 1.6),
                    swayAmp: rand(12, 32),
                    rot: rand(0, Math.PI * 2),
                    rotSpeed: rand(-1.5, 1.5),
                    alpha: rand(0.45, 0.9),
                };

                if (season === 'christmas') {
                    const isCrystal = Math.random() < 0.35;
                    return {
                        ...base,
                        type: isCrystal ? 'snowflake' : 'snowdot',
                        size: isCrystal ? rand(5.5, 10) : rand(2.5, 5),
                        vy: isCrystal ? rand(24, 44) : rand(28, 56),
                        vx: rand(-8, 12),
                        alpha: isCrystal ? rand(0.68, 0.94) : rand(0.62, 0.90),
                    };
                }

                if (season === 'newyear') {
                    const palette = ['#e12a1a', '#f59e0b', '#0d9488', '#3b82f6', '#ec4899', '#fbbf24'];
                    const isSpark = Math.random() < 0.3;
                    return {
                        ...base,
                        type: isSpark ? 'spark' : 'confetti',
                        color: palette[Math.floor(Math.random() * palette.length)],
                        size: isSpark ? rand(3, 6) : rand(5.5, 9),
                        vy: rand(35, 70),
                        vx: rand(-14, 14),
                        flip: rand(0, Math.PI * 2),
                        flipSpeed: rand(2.0, 4.5),
                        alpha: rand(0.38, 0.68),
                    };
                }

                if (season === 'valentine') {
                    const palette = ['#e11d48', '#fb7185', '#f43f5e', '#fda4af'];
                    const isHeart = Math.random() < 0.6;
                    return {
                        ...base,
                        type: isHeart ? 'heart' : 'petal',
                        color: palette[Math.floor(Math.random() * palette.length)],
                        size: isHeart ? rand(6, 10) : rand(4.5, 7.5),
                        vy: rand(24, 46),
                        vx: rand(-10, 12),
                        alpha: rand(0.32, 0.62),
                    };
                }

                if (season === 'avurudu') {
                    const palette = ['#dc2626', '#ef4444', '#f59e0b', '#fbbf24', '#ea580c'];
                    const isSpark = Math.random() < 0.35;
                    return {
                        ...base,
                        type: isSpark ? 'spark' : 'petal',
                        color: palette[Math.floor(Math.random() * palette.length)],
                        size: isSpark ? rand(3, 5.5) : rand(5.5, 9.5),
                        vy: rand(24, 48),
                        vx: rand(6, 20),
                        alpha: rand(0.35, 0.65),
                    };
                }

                if (season === 'vesak') {
                    const palette = ['#f59e0b', '#fbbf24', '#f97316', '#fde047'];
                    return {
                        ...base,
                        type: 'lantern',
                        color: palette[Math.floor(Math.random() * palette.length)],
                        size: rand(7, 12),
                        vy: -rand(20, 38),
                        vx: rand(-6, 6),
                        alpha: rand(0.36, 0.66),
                    };
                }

                // blackfriday
                const palette = ['#f59e0b', '#fbbf24', '#dc2626', '#ea580c'];
                return {
                    ...base,
                    type: 'spark',
                    color: palette[Math.floor(Math.random() * palette.length)],
                    size: rand(3.5, 6.8),
                    vy: rand(28, 52),
                    vx: rand(-8, 8),
                    alpha: rand(0.35, 0.65),
                };
            }

            function drawSnowflake(p) {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.globalAlpha = p.alpha;

                const r = p.size;
                // Crisp icy-blue outer halo ensures white snow shows clearly over white cards too
                ctx.strokeStyle = 'rgba(56, 189, 248, 0.72)';
                ctx.lineWidth = 2.2;
                ctx.lineCap = 'round';
                for (let i = 0; i < 3; i++) {
                    ctx.beginPath();
                    ctx.moveTo(-r, 0);
                    ctx.lineTo(r, 0);
                    ctx.stroke();
                    ctx.rotate(Math.PI / 3);
                }

                ctx.strokeStyle = 'rgba(255, 255, 255, 0.96)';
                ctx.lineWidth = 1.25;
                for (let i = 0; i < 6; i++) {
                    ctx.beginPath();
                    ctx.moveTo(0, 0);
                    ctx.lineTo(r, 0);
                    ctx.moveTo(r * 0.62, 0);
                    ctx.lineTo(r * 0.82, r * 0.22);
                    ctx.moveTo(r * 0.62, 0);
                    ctx.lineTo(r * 0.82, -r * 0.22);
                    ctx.stroke();
                    ctx.rotate(Math.PI / 3);
                }
                ctx.restore();
            }

            function drawSnowdot(p) {
                ctx.save();
                ctx.globalAlpha = p.alpha;
                const grad = ctx.createRadialGradient(p.x, p.y, 0.4, p.x, p.y, p.size * 1.4);
                grad.addColorStop(0, 'rgba(255, 255, 255, 0.98)');
                grad.addColorStop(0.55, 'rgba(125, 211, 252, 0.88)');
                grad.addColorStop(1, 'rgba(125, 211, 252, 0)');
                ctx.fillStyle = grad;
                ctx.beginPath();
                ctx.arc(p.x, p.y, p.size * 1.4, 0, Math.PI * 2);
                ctx.fill();
                ctx.restore();
            }

            function drawConfetti(p) {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.scale(Math.cos(p.flip), 1);
                ctx.globalAlpha = p.alpha;
                ctx.fillStyle = p.color;
                ctx.fillRect(-p.size * 0.5, -p.size * 0.28, p.size, p.size * 0.56);
                ctx.restore();
            }

            function drawSpark(p) {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.globalAlpha = p.alpha * (0.7 + 0.3 * Math.sin(p.phase * 2));
                ctx.fillStyle = p.color;
                const r = p.size;
                ctx.beginPath();
                for (let i = 0; i < 4; i++) {
                    ctx.lineTo(0, -r);
                    ctx.quadraticCurveTo(0, 0, r, 0);
                    ctx.rotate(Math.PI / 2);
                }
                ctx.closePath();
                ctx.fill();
                ctx.restore();
            }

            function drawHeart(p) {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(Math.sin(p.phase) * 0.25);
                ctx.globalAlpha = p.alpha;
                ctx.fillStyle = p.color;
                const s = p.size * 0.6;
                ctx.beginPath();
                ctx.moveTo(0, s * 0.4);
                ctx.bezierCurveTo(0, -s * 0.5, -s * 1.3, -s * 0.5, -s * 1.3, s * 0.35);
                ctx.bezierCurveTo(-s * 1.3, s * 1.0, 0, s * 1.45, 0, s * 1.8);
                ctx.bezierCurveTo(0, s * 1.45, s * 1.3, s * 1.0, s * 1.3, s * 0.35);
                ctx.bezierCurveTo(s * 1.3, -s * 0.5, 0, -s * 0.5, 0, s * 0.4);
                ctx.fill();
                ctx.restore();
            }

            function drawPetal(p) {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.globalAlpha = p.alpha;
                ctx.fillStyle = p.color;
                ctx.beginPath();
                ctx.ellipse(0, 0, p.size * 0.65, p.size * 0.36, 0, 0, Math.PI * 2);
                ctx.fill();
                ctx.restore();
            }

            function drawLantern(p) {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.globalAlpha = p.alpha;

                // Warm outer lantern glow
                const glow = ctx.createRadialGradient(0, 0, 1, 0, 0, p.size * 1.7);
                glow.addColorStop(0, 'rgba(254, 240, 138, 0.95)');
                glow.addColorStop(0.5, 'rgba(251, 146, 60, 0.45)');
                glow.addColorStop(1, 'rgba(251, 146, 60, 0)');
                ctx.fillStyle = glow;
                ctx.beginPath();
                ctx.arc(0, 0, p.size * 1.7, 0, Math.PI * 2);
                ctx.fill();

                // Octagonal / diamond Vesak koodu body
                const r = p.size * 0.72;
                ctx.fillStyle = p.color;
                ctx.strokeStyle = 'rgba(180, 83, 9, 0.65)';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(0, -r);
                ctx.lineTo(r * 0.78, 0);
                ctx.lineTo(0, r);
                ctx.lineTo(-r * 0.78, 0);
                ctx.closePath();
                ctx.fill();
                ctx.stroke();

                // Delicate tassels
                ctx.strokeStyle = 'rgba(249, 115, 22, 0.7)';
                ctx.beginPath();
                ctx.moveTo(0, r);
                ctx.lineTo(0, r * 1.45);
                ctx.stroke();

                ctx.restore();
            }

            function initParticles() {
                const count = getParticleCount();
                particles = [];
                for (let i = 0; i < count; i++) {
                    particles.push(createParticle(true));
                }
            }

            function step(timestamp) {
                if (!lastTime) lastTime = timestamp;
                const dt = Math.min((timestamp - lastTime) / 1000, 0.05);
                lastTime = timestamp;

                ctx.clearRect(0, 0, width, height);

                for (let i = 0; i < particles.length; i++) {
                    const p = particles[i];
                    p.phase += p.swaySpeed * dt;
                    p.rot += p.rotSpeed * dt;
                    if (p.flipSpeed) p.flip += p.flipSpeed * dt;

                    p.x += (p.vx + Math.sin(p.phase) * p.swayAmp * 0.45) * dt;
                    p.y += p.vy * dt;

                    // Wrap horizontally
                    if (p.x < -30) p.x = width + 25;
                    if (p.x > width + 30) p.x = -25;

                    // Recycle vertically
                    if (season === 'vesak') {
                        if (p.y < -40) {
                            particles[i] = createParticle(false);
                        }
                    } else if (p.y > height + 40) {
                        particles[i] = createParticle(false);
                    }

                    switch (p.type) {
                        case 'snowflake': drawSnowflake(p); break;
                        case 'snowdot':   drawSnowdot(p); break;
                        case 'confetti':  drawConfetti(p); break;
                        case 'spark':     drawSpark(p); break;
                        case 'heart':     drawHeart(p); break;
                        case 'petal':     drawPetal(p); break;
                        case 'lantern':   drawLantern(p); break;
                    }
                }

                rafId = window.requestAnimationFrame(step);
            }

            resizeCanvas();
            initParticles();
            rafId = window.requestAnimationFrame(step);

            let resizeTimer = null;
            window.addEventListener('resize', () => {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => {
                    resizeCanvas();
                    initParticles();
                }, 200);
            });

            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    if (rafId) {
                        window.cancelAnimationFrame(rafId);
                        rafId = null;
                    }
                } else if (!rafId) {
                    lastTime = 0;
                    rafId = window.requestAnimationFrame(step);
                }
            });
        })();
    </script>
@endif
