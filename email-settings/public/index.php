<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>KMC Email System</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: Arial, Helvetica, sans-serif;
      background: linear-gradient(135deg, #f3f8ff 0%, #eef7f5 100%);
      color: #123;
    }
    a { text-decoration: none; }
    .topbar {
      max-width: 1180px;
      margin: 0 auto;
      padding: 24px 28px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .logo {
      font-size: 32px;
      font-weight: 800;
      letter-spacing: -2px;
      color: #0d1b2a;
    }
    .logo span { color: #1cb79a; }
    .nav {
      display: flex;
      gap: 18px;
      align-items: center;
      font-weight: 600;
    }
    .nav a {
      color: #234;
      opacity: 0.8;
    }
    .nav .button {
      background: #0d1b2a;
      color: #fff;
      padding: 11px 18px;
      border-radius: 10px;
    }
    .landing {
      max-width: 1180px;
      margin: 0 auto;
      padding: 30px 28px 80px;
    }
    .hero {
      display: grid;
      grid-template-columns: 1.3fr 0.9fr;
      gap: 40px;
      align-items: center;
      padding: 40px 0 20px;
    }
    .tag {
      display: inline-block;
      background: rgba(28,183,154,0.12);
      color: #0b7d6d;
      border-radius: 999px;
      padding: 8px 14px;
      font-size: 12px;
      font-weight: 700;
      letter-spacing: 1.5px;
      margin-bottom: 18px;
    }
    h1 {
      font-size: clamp(2.5rem, 5vw, 4.3rem);
      line-height: 1.08;
      margin: 0 0 18px;
      letter-spacing: -3px;
      color: #0f1c2d;
    }
    .hero p {
      font-size: 1.08rem;
      line-height: 1.7;
      color: #53657a;
      margin-bottom: 28px;
      max-width: 620px;
    }
    .actions {
      display: flex;
      flex-wrap: wrap;
      gap: 16px;
    }
    .primary, .secondary {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 14px 22px;
      border-radius: 12px;
      font-weight: 700;
      transition: 0.2s ease;
    }
    .primary {
      background: #0d1b2a;
      color: #fff;
      box-shadow: 0 10px 25px rgba(13,27,42,0.18);
    }
    .secondary {
      background: #fff;
      color: #123;
      border: 1px solid #dfe9f1;
    }
    .hero-card {
      background: rgba(255,255,255,0.9);
      border: 1px solid rgba(17, 38, 59, 0.08);
      border-radius: 24px;
      padding: 28px;
      box-shadow: 0 20px 45px rgba(13,27,42,0.08);
    }
    .status {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 16px 18px;
      border-radius: 14px;
      background: #f3faf8;
      border: 1px solid #d9f0ea;
      margin-bottom: 18px;
      font-weight: 700;
    }
    .dot {
      width: 12px;
      height: 12px;
      border-radius: 50%;
      background: #18b68b;
      box-shadow: 0 0 0 6px rgba(24,182,139,0.12);
    }
    .mini-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
      margin-top: 18px;
    }
    .mini-box {
      background: #f7f9fb;
      border: 1px solid #e9edf3;
      border-radius: 16px;
      padding: 18px;
    }
    .mini-box span {
      display: block;
      font-size: 11px;
      letter-spacing: 1.3px;
      color: #6c7d90;
      font-weight: 700;
      margin-bottom: 10px;
    }
    .mini-box strong {
      font-size: 1.15rem;
      color: #17314d;
    }
    .features {
      margin-top: 30px;
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 22px;
    }
    .feature {
      background: rgba(255,255,255,0.88);
      border: 1px solid rgba(17, 38, 59, 0.08);
      border-radius: 18px;
      padding: 26px 22px;
      box-shadow: 0 8px 30px rgba(9, 24, 33, 0.04);
    }
    .feature .icon {
      width: 52px;
      height: 52px;
      display: grid;
      place-items: center;
      border-radius: 14px;
      background: #ecf9f5;
      color: #0a8a74;
      font-size: 24px;
      margin-bottom: 16px;
    }
    .feature h3 {
      margin: 0 0 10px;
      font-size: 1.1rem;
      color: #12263d;
    }
    .feature p {
      margin: 0;
      color: #5d7085;
      line-height: 1.6;
    }
    @media (max-width: 840px) {
      .hero, .features { grid-template-columns: 1fr; }
      .topbar { flex-direction: column; gap: 16px; }
      .nav { flex-wrap: wrap; justify-content: center; }
    }
  </style>
</head>
<body>
  <header class="topbar">
    <div class="logo">K<span>MC</span></div>
    <nav class="nav">
      <a href="#features">Features</a>
      <a href="admin.php">Admin</a>
      <a class="button" href="admin.php">Open Dashboard</a>
    </nav>
  </header>

  <main class="landing">
    <section class="hero">
      <div>
        <div class="tag">EMAIL MANAGEMENT SYSTEM</div>
        <h1>Secure email control for your KMC project.</h1>
        <p>
          Manage your SMTP configuration, save delivery settings, and test outgoing messages from a simple admin dashboard built for reliability and security.
        </p>
        <div class="actions">
          <a class="primary" href="admin.php">Open Admin Panel</a>
          <a class="secondary" href="#features">See Features</a>
        </div>
      </div>

      <div class="hero-card">
        <div class="status">
          <span>System status</span>
          <span class="dot" aria-label="Online"></span>
        </div>

        <div class="mini-grid">
          <div class="mini-box">
            <span>SMTP host</span>
            <strong>mail.kmcportal.com.my</strong>
          </div>
          <div class="mini-box">
            <span>Security</span>
            <strong>SSL/TLS</strong>
          </div>
          <div class="mini-box">
            <span>Port</span>
            <strong>465</strong>
          </div>
          <div class="mini-box">
            <span>Access</span>
            <strong>Admin</strong>
          </div>
        </div>
      </div>
    </section>

    <section id="features" class="features">
      <article class="feature">
        <div class="icon">✉</div>
        <h3>SMTP Configuration</h3>
        <p>Set server details, sender email, encryption mode, and reply-to address from one place.</p>
      </article>

      <article class="feature">
        <div class="icon">🔐</div>
        <h3>Secure Storage</h3>
        <p>Passwords are encrypted before they are saved, and the dashboard protects sensitive system access.</p>
      </article>

      <article class="feature">
        <div class="icon">✅</div>
        <h3>Test Delivery</h3>
        <p>Send an email to verify the saved settings really work before using it in production.</p>
      </article>
    </section>
  </main>
</body>
</html>
