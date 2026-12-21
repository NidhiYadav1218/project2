<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Smart Digital Menu Display</title>
<link rel="icon" type="image/svg+xml" href="./assets/images/favicon.svg"><link rel="icon" type="image/png" href="./assets/images/favicon.png">
<style>
  * { margin:0; padding:0; box-sizing:border-box; }

  body {
    height:100vh;
    width:100%;
    overflow:hidden;
    background: radial-gradient(circle at 50% 30%, #10182b 0%, #060a14 60%, #020308 100%);
    font-family: 'Segoe UI', Arial, sans-serif;
    display:flex;
    align-items:center;
    justify-content:center;
    position:relative;
  }

  /* animated particle canvas background */
  #bg-canvas {
    position:fixed;
    top:0; left:0;
    width:100%; height:100%;
    z-index:0;
  }

  .splash-wrap {
    position:relative;
    z-index:2;
    display:flex;
    flex-direction:column;
    align-items:center;
    text-align:center;
  }

  /* ===== LOGO (drawn with SVG stroke animation, no images) ===== */
  .logo-box {
    width:220px;
    height:220px;
    position:relative;
    margin-bottom:10px;
  }

  .logo-box svg {
    width:100%;
    height:100%;
    overflow:visible;
  }

  .plate-ring {
    fill:none;
    stroke:url(#ringGrad);
    stroke-width:4;
    stroke-linecap:round;
    stroke-dasharray:660;
    stroke-dashoffset:660;
    animation: drawRing 1.8s cubic-bezier(.65,0,.35,1) forwards, spinRing 8s linear infinite 2s;
    transform-origin:center;
  }

  .fork, .spoon {
    fill:none;
    stroke:#ffffff;
    stroke-width:5;
    stroke-linecap:round;
    stroke-linejoin:round;
    stroke-dasharray:300;
    stroke-dashoffset:300;
    opacity:0;
    animation: drawUtensil 1.1s ease forwards;
  }
  .fork { animation-delay:1.9s; }
  .spoon { animation-delay:2.3s; }

  .signal-dot {
    fill:#00e6b8;
    opacity:0;
    animation: pulseDot 1.6s ease-in-out infinite;
    animation-delay:3.2s;
  }
  .signal-dot:nth-child(2){ animation-delay:3.4s; }
  .signal-dot:nth-child(3){ animation-delay:3.6s; }

  @keyframes drawRing {
    to { stroke-dashoffset:0; }
  }
  @keyframes spinRing {
    to { transform:rotate(360deg); }
  }
  @keyframes drawUtensil {
    to { stroke-dashoffset:0; opacity:1; }
  }
  @keyframes pulseDot {
    0%,100% { opacity:0.25; r:4; }
    50% { opacity:1; r:6; }
  }

  .logo-glow {
    position:absolute;
    top:50%; left:50%;
    width:180px; height:180px;
    transform:translate(-50%,-50%);
    border-radius:50%;
    background: radial-gradient(circle, rgba(0,230,184,0.25) 0%, rgba(0,230,184,0) 70%);
    animation: glowPulse 3s ease-in-out infinite;
    animation-delay:2.6s;
    opacity:0;
  }
  @keyframes glowPulse {
    0%{opacity:0;}
    20%{opacity:1;}
    50%{transform:translate(-50%,-50%) scale(1.15);}
    100%{opacity:0.4;}
  }

  /* ===== TEXT ===== */
  .brand-name {
    font-size:2.6rem;
    font-weight:700;
    letter-spacing:2px;
    color:#ffffff;
    margin-top:18px;
    opacity:0;
    transform:translateY(15px);
    animation: fadeUp 0.9s ease forwards;
    animation-delay:2.9s;
  }
  .brand-name span {
    background: linear-gradient(90deg,#00e6b8,#3ea6ff);
    -webkit-background-clip:text;
    background-clip:text;
    color:transparent;
  }

  .tagline {
    font-size:0.95rem;
    letter-spacing:4px;
    text-transform:uppercase;
    color:#8fa3c0;
    margin-top:8px;
    opacity:0;
    transform:translateY(10px);
    animation: fadeUp 0.9s ease forwards;
    animation-delay:3.2s;
  }

  .sub-line {
    font-size:0.8rem;
    color:#54657f;
    margin-top:14px;
    opacity:0;
    animation: fadeUp 0.9s ease forwards;
    animation-delay:3.5s;
  }

  @keyframes fadeUp {
    to { opacity:1; transform:translateY(0); }
  }

  /* ===== LOADING BAR ===== */
  .loader-track {
    width:260px;
    height:4px;
    background:rgba(255,255,255,0.08);
    border-radius:4px;
    margin-top:34px;
    overflow:hidden;
    opacity:0;
    animation: fadeUp 0.6s ease forwards;
    animation-delay:3.7s;
  }
  .loader-fill {
    height:100%;
    width:0%;
    background:linear-gradient(90deg,#00e6b8,#3ea6ff);
    border-radius:4px;
    animation: loadFill 2.2s ease forwards;
    animation-delay:3.8s;
  }
  @keyframes loadFill {
    to { width:100%; }
  }

  .loader-text {
    margin-top:10px;
    font-size:0.72rem;
    letter-spacing:2px;
    color:#4f6178;
    opacity:0;
    animation: fadeUp 0.6s ease forwards;
    animation-delay:3.9s;
  }

  /* ===== GET STARTED BUTTON ===== */
  .start-btn {
    margin-top:30px;
    padding:12px 36px;
    font-size:0.9rem;
    font-weight:600;
    letter-spacing:1px;
    color:#020308;
    background:linear-gradient(90deg,#00e6b8,#3ea6ff);
    border:none;
    border-radius:30px;
    cursor:pointer;
    opacity:0;
    transform:translateY(15px);
    animation: fadeUp 0.7s ease forwards;
    animation-delay:5s;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    box-shadow:0 0 0 rgba(0,230,184,0);
  }
  .start-btn:hover {
    transform:translateY(-2px) scale(1.03);
    box-shadow:0 8px 20px rgba(0,230,184,0.35);
  }
  .start-btn:active {
    transform:translateY(0) scale(0.97);
  }

  footer {
    position:fixed;
    bottom:16px;
    width:100%;
    text-align:center;
    font-size:0.7rem;
    color:#33415a;
    letter-spacing:1px;
    z-index:2;
  }

  @media (max-width:480px){
    .logo-box{width:160px;height:160px;}
    .brand-name{font-size:1.8rem;}
    .tagline{font-size:0.75rem;letter-spacing:2px;}
    .loader-track{width:200px;}
  }
</style>
</head>
<body>

<canvas id="bg-canvas"></canvas>

<div class="splash-wrap">

  <div class="logo-box">
    <div class="logo-glow"></div>
    <svg viewBox="0 0 220 220">
      <defs>
        <linearGradient id="ringGrad" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" stop-color="#00e6b8"/>
          <stop offset="100%" stop-color="#3ea6ff"/>
        </linearGradient>
      </defs>

      <!-- outer plate ring -->
      <circle class="plate-ring" cx="110" cy="110" r="95"/>

      <!-- fork (left) -->
      <path class="fork" d="M78,60 L78,95 M70,60 L70,85 Q70,95 78,95 M86,60 L86,85 Q86,95 78,95 M78,95 L78,150"/>

      <!-- spoon (right) -->
      <path class="spoon" d="M142,60 C130,60 124,72 124,84 C124,96 132,102 142,102 C152,102 160,96 160,84 C160,72 154,60 142,60 M142,102 L142,150"/>

      <!-- signal / smart dots above -->
      <circle class="signal-dot" cx="95" cy="38" r="4"/>
      <circle class="signal-dot" cx="110" cy="30" r="4"/>
      <circle class="signal-dot" cx="125" cy="38" r="4"/>
    </svg>
  </div>

  <h1 class="brand-name">SMART<span>MENU</span></h1>
  <div class="tagline">Smart Digital Menu System</div>

  <div class="loader-track">
    <div class="loader-fill"></div>
  </div>
  <div class="loader-text">LOADING SYSTEM...</div>

  <button class="start-btn" id="getStartedBtn">GET STARTED</button>

</div>

<footer>&copy; <span id="year"></span> Smart Menu Display System — All Rights Reserved</footer>

<script>
  document.getElementById('year').textContent = new Date().getFullYear();

  // particle background animation
  const canvas = document.getElementById('bg-canvas');
  const ctx = canvas.getContext('2d');
  let w, h, particles = [];

  function resize(){
    w = canvas.width = window.innerWidth;
    h = canvas.height = window.innerHeight;
  }
  window.addEventListener('resize', resize);
  resize();

  const COUNT = 60;
  for(let i=0;i<COUNT;i++){
    particles.push({
      x: Math.random()*w,
      y: Math.random()*h,
      r: Math.random()*1.8+0.4,
      vx: (Math.random()-0.5)*0.25,
      vy: (Math.random()-0.5)*0.25,
      a: Math.random()*0.5+0.15
    });
  }

  function draw(){
    ctx.clearRect(0,0,w,h);
    ctx.fillStyle = '#00e6b8';
    for(const p of particles){
      p.x += p.vx;
      p.y += p.vy;
      if(p.x<0) p.x=w; if(p.x>w) p.x=0;
      if(p.y<0) p.y=h; if(p.y>h) p.y=0;
      ctx.globalAlpha = p.a;
      ctx.beginPath();
      ctx.arc(p.x,p.y,p.r,0,Math.PI*2);
      ctx.fill();
    }
    ctx.globalAlpha = 1;
    requestAnimationFrame(draw);
  }
  draw();

  // clicking "Get Started" moves to the next step in the flow
  document.getElementById('getStartedBtn').addEventListener('click', function(){
    window.location.href = "customer/dashboard.php";   // splash -> home (welcome page removed)
  });
</script>

</body>
</html>
