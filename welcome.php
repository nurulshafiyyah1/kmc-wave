<?php
require_once __DIR__ . '/auth.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KMC WAVE</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        
        @font-face {
            font-family: 'Runethia';
            src: url('fonts/Runethia.otf') format('opentype');
            font-weight: normal;
            font-style: normal;
            font-display: swap;
        }

        @font-face {
            font-family: 'Bilgon';
            src: url('fonts/Bilgeon.otf') format('opentype'),
                 url('fonts/Bilgeon.ttf') format('truetype');
            font-weight: normal;
            font-style: normal;
            font-display: swap;
        }

        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            font-family: 'Segoe UI', system-ui, -apple-system, BlinkMacSystemFont, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #0d1b2a 0%, #1b263b 40%, #203a5c 75%, #2a4b7c 100%);
            color: #ffffff;
            cursor: pointer;
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
            user-select: none;
        }

        body::after {
            display: none !important;
        }

        .splash-wrapper {
            position: relative;
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
            box-sizing: border-box;
            z-index: 2;
            transition: opacity 0.35s ease, transform 0.35s ease;
        }

        .splash-wrapper.fade-out {
            opacity: 0;
            transform: scale(0.98);
        }

        .ambient-glow {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: min(650px, 90vw);
            height: min(650px, 90vw);
            background: radial-gradient(circle, rgba(56, 189, 248, 0.15) 0%, rgba(37, 99, 235, 0.08) 45%, transparent 70%);
            border-radius: 50%;
            filter: blur(40px);
            pointer-events: none;
            animation: pulseGlow 6s ease-in-out infinite alternate;
            z-index: 1;
        }

        @keyframes pulseGlow {
            0% {
                transform: translate(-50%, -50%) scale(0.9);
                opacity: 0.7;
            }
            100% {
                transform: translate(-50%, -50%) scale(1.15);
                opacity: 1;
            }
        }

        .wave-bg {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 220px;
            pointer-events: none;
            overflow: hidden;
            z-index: 1;
            opacity: 0.35;
        }

        .wave-bg svg {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 200%;
            height: 100%;
            animation: waveMotion 16s linear infinite;
        }

        .wave-bg svg.wave-2 {
            opacity: 0.5;
            animation: waveMotion 11s linear infinite reverse;
        }

        @keyframes waveMotion {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }

        .brand-box {
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            max-width: min(960px, 96vw);
            width: 100%;
            overflow: visible;
            animation: fadeInUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }

        .system-title {
            margin: 0;
            font-size: clamp(2.6rem, 7.5vw, 5.2rem);
            line-height: 1.5;
            color: #ffffff;
            display: inline-flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
            gap: 20px;
            flex-wrap: nowrap;
            white-space: nowrap;
            overflow: visible;
            filter: drop-shadow(0 4px 18px rgba(0, 0, 0, 0.45));
        }

        .title-kmc {
            color: #ffffff;
            font-weight: 800;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            font-family: 'Segoe UI', system-ui, -apple-system, BlinkMacSystemFont, sans-serif;
            flex-shrink: 0;
            line-height: 1;
        }

        .title-wave {
            font-family: 'Runethia', 'Bilgon', cursive, serif;
            background: linear-gradient(
                115deg,
                #38bdf8 0%,
                #60a5fa 22%,
                #bae6fd 40%,
                #ffffff 50%,
                #bae6fd 60%,
                #60a5fa 78%,
                #38bdf8 100%
            );
            background-size: 260% 100%;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-weight: normal;
            font-size: 0.95em;
            line-height: 1.5;
            padding: 0.4em 0.15em 0.25em;
            position: relative;
            letter-spacing: 0.04em;
            text-transform: none;
            display: inline-block;
            white-space: nowrap;
            flex-shrink: 0;
            overflow: visible;
            animation: textWaterShimmer 4s ease-in-out infinite alternate,
                       textWaveFloat 3.2s ease-in-out infinite;
        }

        @keyframes textWaterShimmer {
            0% {
                background-position: 0% 50%;
            }
            100% {
                background-position: 100% 50%;
            }
        }

        @keyframes textWaveFloat {
            0%, 100% {
                transform: translateY(0px) rotate(0deg);
                filter: drop-shadow(0 2px 10px rgba(56, 189, 248, 0.35));
            }
            50% {
                transform: translateY(-4px) rotate(0.4deg);
                filter: drop-shadow(0 6px 18px rgba(56, 189, 248, 0.7));
            }
        }

        .wave-line {
            width: 120px;
            height: 4px;
            background: linear-gradient(90deg, transparent, #38bdf8, #93c5fd, #38bdf8, transparent);
            background-size: 200% 100%;
            border-radius: 2px;
            margin: 24px auto 18px;
            animation: waveLineFlow 3.5s linear infinite;
        }

        @keyframes waveLineFlow {
            0% {
                background-position: 200% 0;
            }
            100% {
                background-position: -200% 0;
            }
        }

        .system-subtitle {
            margin: 0;
            font-size: clamp(0.85rem, 2.2vw, 1.15rem);
            font-weight: 400;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #cbd5e1;
            opacity: 0.92;
            line-height: 1.6;
            max-width: 90%;
        }

        .enter-hint {
            position: absolute;
            bottom: 48px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            color: #94a3b8;
            font-size: 0.88rem;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            font-weight: 500;
            animation: pulseHint 2.4s ease-in-out infinite;
            pointer-events: none;
            white-space: nowrap;
        }

        .hint-icon {
            width: 24px;
            height: 24px;
            stroke: currentColor;
            stroke-width: 2;
            fill: none;
            animation: bounceDown 1.8s ease-in-out infinite;
        }

        @keyframes bounceDown {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(6px); }
            60% { transform: translateY(3px); }
        }

        @keyframes pulseHint {
            0%, 100% { opacity: 0.55; }
            50% { opacity: 0.95; color: #38bdf8; }
        }

        @keyframes fadeInUp {
            0% {
                opacity: 0;
                transform: translateY(24px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .click-ripple {
            position: absolute;
            border-radius: 50%;
            transform: translate(-50%, -50%) scale(0);
            background: radial-gradient(circle, rgba(56, 189, 248, 0.4) 0%, rgba(96, 165, 250, 0.15) 50%, transparent 70%);
            pointer-events: none;
            animation: rippleAnim 0.6s cubic-bezier(0.1, 0.8, 0.3, 1) forwards;
            z-index: 10;
        }

        @keyframes rippleAnim {
            0% {
                width: 0;
                height: 0;
                opacity: 1;
            }
            100% {
                width: 600px;
                height: 600px;
                opacity: 0;
            }
        }

        .screen-link {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            z-index: 3;
            text-decoration: none;
            outline: none;
        }

        @media (max-width: 480px) {
            .system-title {
                gap: 10px;
                font-size: clamp(1.8rem, 8vw, 2.6rem);
            }
            .system-subtitle {
                letter-spacing: 0.08em;
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>

    <div class="ambient-glow" aria-hidden="true"></div>

    <div class="wave-bg" aria-hidden="true">
        <svg class="wave-1" viewBox="0 0 1200 120" preserveAspectRatio="none">
            <path d="M0,0 C150,90 350,-40 500,50 C650,140 900,10 1200,60 L1200,120 L0,120 Z" fill="rgba(56, 189, 248, 0.12)"></path>
        </svg>
        <svg class="wave-2" viewBox="0 0 1200 120" preserveAspectRatio="none">
            <path d="M0,30 C200,10 400,90 600,40 C800,-10 1000,70 1200,30 L1200,120 L0,120 Z" fill="rgba(30, 58, 138, 0.25)"></path>
        </svg>
    </div>

    <a href="index.php" class="screen-link" id="enterLink" aria-label="Enter KMC WAVE System"></a>

    <div class="splash-wrapper" id="splashWrapper">
        <div class="brand-box">
            <h1 class="system-title">
                <span class="title-kmc">KMC</span>
                <span class="title-wave">WAVE</span>
            </h1>

            <div class="wave-line"></div>
            <p class="system-subtitle">Workplace Attendance, Verification and Engagement System</p>
        </div>

        <div class="enter-hint">
            <span>Click anywhere to enter</span>
            <svg class="hint-icon" viewBox="0 0 24 24">
                <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
        </div>
    </div>

    <script>
        (function() {
            var destination = 'index.php?entered=1';
            var entered = false;

            function navigateToDashboard(e) {
                if (entered) return;
                entered = true;

                var x = (e && e.clientX) ? e.clientX : window.innerWidth / 2;
                var y = (e && e.clientY) ? e.clientY : window.innerHeight / 2;

                var ripple = document.createElement('div');
                ripple.className = 'click-ripple';
                ripple.style.left = x + 'px';
                ripple.style.top = y + 'px';
                document.body.appendChild(ripple);

                var wrapper = document.getElementById('splashWrapper');
                if (wrapper) {
                    wrapper.classList.add('fade-out');
                }

                setTimeout(function() {
                    window.location.href = destination;
                }, 220);
            }

            window.addEventListener('click', function(e) {
                e.preventDefault();
                navigateToDashboard(e);
            });

            window.addEventListener('touchend', function(e) {
                e.preventDefault();
                var touch = e.changedTouches ? e.changedTouches[0] : null;
                navigateToDashboard(touch);
            });

            window.addEventListener('keydown', function(e) {
                navigateToDashboard(null);
            });
        })();
    </script>
</body>
</html>
