<!DOCTYPE html>
<html lang="en">
  <head>
    <?= view_theme_style() ?>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= e(setting('brand_name')) ?> — Affordable Data Bundles in Ghana</title>
    <meta
      name="description"
      content="Buy MTN, AirtelTigo and Telecel data bundles at the best prices in Ghana. Instant delivery, reseller accounts, and a powerful API."
    />
    <link rel="icon" href="<?= e(setting('brand_logo_url') ?: '/assets/logo.png') ?>" />
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
      @import url("https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap");
      * {
        font-family: "Inter", sans-serif;
      }
      .gradient-hero {
        background: linear-gradient(
          135deg,
          #0f172a 0%,
          #1e3a5f 50%,
          #0f172a 100%
        );
      }
      .gradient-card {
        background: linear-gradient(135deg, #1e40af, #3b82f6);
      }
      .glow {
        box-shadow: 0 0 40px rgba(59, 130, 246, 0.3);
      }
      .network-badge {
        backdrop-filter: blur(10px);
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.2);
      }
      .float {
        animation: fadeUp 0.45s ease-out both;
      }
      @keyframes fadeUp {
        from {
          opacity: 0;
          transform: translateY(20px);
        }
        to {
          opacity: 1;
          transform: translateY(0);
        }
      }
      .fade-up {
        animation: fadeUp 0.6s ease forwards;
      }
      .delay-1 {
        animation-delay: 0.1s;
        opacity: 0;
      }
      .delay-2 {
        animation-delay: 0.2s;
        opacity: 0;
      }
      .delay-3 {
        animation-delay: 0.3s;
        opacity: 0;
      }
      .delay-4 {
        animation-delay: 0.4s;
        opacity: 0;
      }
      html {
        scroll-behavior: smooth;
        scroll-padding-top: 5rem;
      }
      body {
        text-rendering: optimizeLegibility;
      }
      .gradient-hero {
        background:
          radial-gradient(ellipse at 78% 24%, rgba(37, 99, 235, 0.2), transparent 34%),
          linear-gradient(135deg, #0b1224 0%, #142d4b 52%, #0b1224 100%);
      }
      .network-badge,
      #features .grid > div,
      #testimonials .grid > div,
      #faq .space-y-4 > div {
        transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
      }
      .network-badge:hover,
      #features .grid > div:hover,
      #testimonials .grid > div:hover,
      #faq .space-y-4 > div:hover {
        transform: translateY(-2px);
        border-color: rgba(96, 165, 250, 0.42);
        box-shadow: 0 12px 28px rgba(2, 6, 23, 0.22);
      }
      a:focus-visible, button:focus-visible {
        outline: 3px solid #67e8f9;
        outline-offset: 3px;
      }
      @media (prefers-reduced-motion: reduce) {
        html { scroll-behavior: auto; }
        *, *::before, *::after {
          animation: none !important;
          transition-duration: 0.01ms !important;
        }
        .fade-up { opacity: 1 !important; transform: none !important; }
      }
    </style>
    <link rel="stylesheet" href="/assets/site-theme.css?v=1">
  </head>
  <body class="site-marketing bg-slate-950 text-white">
    <!-- ── Navbar ─────────────────────────────────────────────────────────── -->
    <nav
      class="fixed top-0 left-0 right-0 z-50 bg-slate-950/80 backdrop-blur-md border-b border-white/5"
    >
      <div
        class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between"
      >
        <a href="/" class="flex items-center gap-2">
          <img
            src="<?= e(setting('brand_logo_url') ?: '/assets/logo.png') ?>"
            alt="BDOZ"
            class="h-8 w-auto"
          />
          <span class="font-bold text-white hidden sm:block"
            ><?= e(setting('brand_name')) ?></span
          >
        </a>
        <div class="flex items-center gap-3">
          <a
            href="/login"
            class="text-sm text-slate-300 hover:text-white transition px-3 py-2"
            >Sign In</a
          >
          <a
            href="/register"
            class="text-sm font-semibold bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 rounded-xl transition"
            >Get Started</a
          >
        </div>
      </div>
    </nav>

    <!-- ── Hero ───────────────────────────────────────────────────────────── -->
    <section
      class="gradient-hero min-h-screen flex items-center pt-16 relative overflow-hidden"
    >
      <!-- Background blobs -->
      <div
        class="absolute top-20 left-10 w-72 h-72 bg-blue-600/20 rounded-full blur-3xl pointer-events-none"
      ></div>
      <div
        class="absolute bottom-20 right-10 w-96 h-96 bg-indigo-600/20 rounded-full blur-3xl pointer-events-none"
      ></div>

      <div class="max-w-6xl mx-auto px-4 sm:px-6 py-20 w-full">
        
        <?php include BASE_PATH . '/views/partials/_seasonal_dashboard.php'; ?>
        <div class="grid lg:grid-cols-2 gap-12 items-center">
          <!-- Left -->
          <div>
            <div
              class="inline-flex items-center gap-2 bg-blue-500/10 border border-blue-500/20 text-blue-400 text-xs font-semibold px-3 py-1.5 rounded-full mb-6 fade-up delay-1"
            >
              <span
                class="w-2 h-2 bg-green-400 rounded-full animate-pulse"
              ></span>
              Instant delivery · 24/7 service
            </div>
            <h1
              class="text-4xl sm:text-5xl lg:text-6xl font-black leading-tight mb-6 fade-up delay-2"
            >
              Ghana's Best<br />
              <span
                class="text-transparent bg-clip-text bg-gradient-to-r from-blue-400 to-cyan-400"
                >Data Bundle</span
              ><br />
              Platform
            </h1>
            <p
              class="text-slate-400 text-lg mb-8 leading-relaxed fade-up delay-3"
            >
              Buy MTN, AirtelTigo and Telecel data at unbeatable prices. Resell
              to your customers, earn commissions, and grow your business.
            </p>
            <div class="flex flex-wrap gap-3 fade-up delay-4">
              <a
                href="/register"
                class="bg-blue-600 hover:bg-blue-500 text-white font-bold px-6 py-3 rounded-xl transition glow"
              >
                Create Free Account
              </a>
              <a
                href="#how-it-works"
                class="bg-white/10 hover:bg-white/20 text-white font-semibold px-6 py-3 rounded-xl transition border border-white/10"
              >
                How it works
              </a>
            </div>

            <!-- Stats -->
            <div class="grid grid-cols-3 gap-4 mt-12 fade-up delay-4">
              <div>
                <div class="text-2xl font-black text-white">3</div>
                <div class="text-slate-400 text-xs mt-1">Networks</div>
              </div>
              <div>
                <div class="text-2xl font-black text-white">24/7</div>
                <div class="text-slate-400 text-xs mt-1">Availability</div>
              </div>
              <div>
                <div class="text-2xl font-black text-white">Fast</div>
                <div class="text-slate-400 text-xs mt-1">Delivery</div>
              </div>
            </div>
          </div>

          <!-- Right — network cards -->
          <div class="flex flex-col gap-4 float">
            
              <div
                class="network-badge rounded-2xl p-4 flex items-center gap-4"
              >
                <div
                  class="w-12 h-12 rounded-xl bg-gradient-to-br from-yellow-500 to-amber-400 flex items-center justify-center text-xl shrink-0"
                >
                  📶
                </div>
                <div>
                  <div class="font-bold text-white">MTN</div>
                  <div class="text-slate-400 text-sm">Get it at the best price</div>
                </div>
                <div class="ml-auto">
                  <span
                    class="text-xs bg-green-500/20 text-green-400 border border-green-500/30 px-2 py-1 rounded-full font-semibold"
                    >Available</span
                  >
                </div>
              </div>
            
              <div
                class="network-badge rounded-2xl p-4 flex items-center gap-4"
              >
                <div
                  class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-500 to-pink-500 flex items-center justify-center text-xl shrink-0"
                >
                  📡
                </div>
                <div>
                  <div class="font-bold text-white">AirtelTigo</div>
                  <div class="text-slate-400 text-sm">Instant delivery, every time</div>
                </div>
                <div class="ml-auto">
                  <span
                    class="text-xs bg-green-500/20 text-green-400 border border-green-500/30 px-2 py-1 rounded-full font-semibold"
                    >Available</span
                  >
                </div>
              </div>
            
              <div
                class="network-badge rounded-2xl p-4 flex items-center gap-4"
              >
                <div
                  class="w-12 h-12 rounded-xl bg-gradient-to-br from-red-600 to-red-400 flex items-center justify-center text-xl shrink-0"
                >
                  🌐
                </div>
                <div>
                  <div class="font-bold text-white">Telecel</div>
                  <div class="text-slate-400 text-sm">Affordable & always available</div>
                </div>
                <div class="ml-auto">
                  <span
                    class="text-xs bg-green-500/20 text-green-400 border border-green-500/30 px-2 py-1 rounded-full font-semibold"
                    >Available</span
                  >
                </div>
              </div>
            
          </div>
        </div>
      </div>
    </section>

    <!-- ── Features ───────────────────────────────────────────────────────── -->
    <section class="py-20 bg-slate-900" id="features">
      <div class="max-w-6xl mx-auto px-4 sm:px-6">
        <div class="text-center mb-14">
          <h2 class="text-3xl sm:text-4xl font-black mb-4">
            Everything you need to sell data
          </h2>
          <p class="text-slate-400 max-w-xl mx-auto">
            A complete platform for individuals and resellers to buy and sell
            data bundles in Ghana.
          </p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
          
          
            <div
              class="bg-gradient-to-br from-yellow-500/20 to-amber-500/10 border border-yellow-500/20 rounded-2xl p-6 hover:scale-[1.02] transition-transform"
            >
              <div class="text-3xl mb-4">⚡</div>
              <h3 class="font-bold text-white text-lg mb-2">Instant Delivery</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Orders are processed and delivered within seconds after payment.</p>
            </div>
          
            <div
              class="bg-gradient-to-br from-green-500/20 to-emerald-500/10 border border-green-500/20 rounded-2xl p-6 hover:scale-[1.02] transition-transform"
            >
              <div class="text-3xl mb-4">💰</div>
              <h3 class="font-bold text-white text-lg mb-2">Best Prices</h3>
              <p class="text-slate-400 text-sm leading-relaxed">We offer the most competitive data bundle prices across all networks.</p>
            </div>
          
            <div
              class="bg-gradient-to-br from-blue-500/20 to-cyan-500/10 border border-blue-500/20 rounded-2xl p-6 hover:scale-[1.02] transition-transform"
            >
              <div class="text-3xl mb-4">🔗</div>
              <h3 class="font-bold text-white text-lg mb-2">Reseller Links</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Get your own purchase link. Share it and earn on every sale.</p>
            </div>
          
            <div
              class="bg-gradient-to-br from-purple-500/20 to-violet-500/10 border border-purple-500/20 rounded-2xl p-6 hover:scale-[1.02] transition-transform"
            >
              <div class="text-3xl mb-4">🤝</div>
              <h3 class="font-bold text-white text-lg mb-2">Sub-agents</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Recruit sub-agents under you and earn commissions on their sales.</p>
            </div>
          
            <div
              class="bg-gradient-to-br from-pink-500/20 to-rose-500/10 border border-pink-500/20 rounded-2xl p-6 hover:scale-[1.02] transition-transform"
            >
              <div class="text-3xl mb-4">🔌</div>
              <h3 class="font-bold text-white text-lg mb-2">Developer API</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Integrate our data bundle service into your own app with our REST API.</p>
            </div>
          
            <div
              class="bg-gradient-to-br from-indigo-500/20 to-blue-500/10 border border-indigo-500/20 rounded-2xl p-6 hover:scale-[1.02] transition-transform"
            >
              <div class="text-3xl mb-4">📊</div>
              <h3 class="font-bold text-white text-lg mb-2">Full Dashboard</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Track orders, earnings, transactions and manage your team in one place.</p>
            </div>
          
        </div>
      </div>
    </section>

    <!-- ── How it works ───────────────────────────────────────────────────── -->
    <section class="py-20 bg-slate-950" id="how-it-works">
      <div class="max-w-4xl mx-auto px-4 sm:px-6">
        <div class="text-center mb-14">
          <h2 class="text-3xl sm:text-4xl font-black mb-4">
            Get started in minutes
          </h2>
          <p class="text-slate-400">
            Three simple steps to start buying or selling data.
          </p>
        </div>
        <div class="grid sm:grid-cols-3 gap-8">
          
            <div class="text-center">
              <div
                class="w-14 h-14 rounded-2xl bg-blue-600/20 border border-blue-500/30 flex items-center justify-center text-blue-400 font-black text-lg mx-auto mb-4"
              >
                01
              </div>
              <h3 class="font-bold text-white text-lg mb-2">Create Account</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Sign up for free. No setup fees, no hidden charges.</p>
            </div>
          
            <div class="text-center">
              <div
                class="w-14 h-14 rounded-2xl bg-blue-600/20 border border-blue-500/30 flex items-center justify-center text-blue-400 font-black text-lg mx-auto mb-4"
              >
                02
              </div>
              <h3 class="font-bold text-white text-lg mb-2">Top Up Wallet</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Fund your wallet via Paystack — card, mobile money, or bank transfer.</p>
            </div>
          
            <div class="text-center">
              <div
                class="w-14 h-14 rounded-2xl bg-blue-600/20 border border-blue-500/30 flex items-center justify-center text-blue-400 font-black text-lg mx-auto mb-4"
              >
                03
              </div>
              <h3 class="font-bold text-white text-lg mb-2">Buy & Earn</h3>
              <p class="text-slate-400 text-sm leading-relaxed">Buy data for yourself or share your link and earn on every customer sale.</p>
            </div>
          
        </div>
      </div>
    </section>


    <!-- ── Testimonials ───────────────────────────────────────────────────── -->
    <section class="py-20 bg-slate-900" id="testimonials">
      <div class="max-w-6xl mx-auto px-4 sm:px-6">
        <div class="text-center mb-14">
          <h2 class="text-3xl sm:text-4xl font-black mb-4">
            What our users say
          </h2>
          <p class="text-slate-400">
            Trusted by hundreds of resellers and individuals in Ghana.
          </p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
          
            <div class="bg-slate-950 rounded-2xl border border-white/10 p-6">
              <div class="text-yellow-400 mb-4">⭐⭐⭐⭐⭐</div>
              <p class="text-slate-300 text-sm leading-relaxed mb-4">Best prices in the market! I make good commissions selling to my customers.</p>
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-bold">
                  K
                </div>
                <div>
                  <div class="font-bold text-white text-sm">Kofi Mensah</div>
                  <div class="text-slate-500 text-xs">Reseller</div>
                </div>
              </div>
            </div>
          
            <div class="bg-slate-950 rounded-2xl border border-white/10 p-6">
              <div class="text-yellow-400 mb-4">⭐⭐⭐⭐⭐</div>
              <p class="text-slate-300 text-sm leading-relaxed mb-4">Delivery is always instant. I use this service every week for my data needs.</p>
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-bold">
                  A
                </div>
                <div>
                  <div class="font-bold text-white text-sm">Ama Serwaa</div>
                  <div class="text-slate-500 text-xs">Individual User</div>
                </div>
              </div>
            </div>
          
            <div class="bg-slate-950 rounded-2xl border border-white/10 p-6">
              <div class="text-yellow-400 mb-4">⭐⭐⭐⭐⭐</div>
              <p class="text-slate-300 text-sm leading-relaxed mb-4">The sub-agent feature is amazing. I earn passive income from my team.</p>
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-bold">
                  Y
                </div>
                <div>
                  <div class="font-bold text-white text-sm">Yaw Boateng</div>
                  <div class="text-slate-500 text-xs">Sub-agent</div>
                </div>
              </div>
            </div>
          
        </div>
      </div>
    </section>

    <!-- ── FAQ ────────────────────────────────────────────────────────────── -->
    <section class="py-20 bg-slate-950" id="faq">
      <div class="max-w-3xl mx-auto px-4 sm:px-6">
        <div class="text-center mb-14">
          <h2 class="text-3xl sm:text-4xl font-black mb-4">
            Frequently asked questions
          </h2>
          <p class="text-slate-400">
            Got questions? We've got answers.
          </p>
        </div>
        <div class="space-y-4">
          
            <div class="bg-slate-900 rounded-2xl border border-white/10">
              <button class="w-full p-5 text-left flex items-center justify-between" onclick="toggleFaq(this)">
                <span class="text-white font-semibold">How fast is delivery?</span>
                <svg class="w-5 h-5 text-slate-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>
              <div class="px-5 pb-5 text-slate-400 text-sm hidden">
                Orders are usually delivered within seconds after payment confirmation.
              </div>
            </div>
          
            <div class="bg-slate-900 rounded-2xl border border-white/10">
              <button class="w-full p-5 text-left flex items-center justify-between" onclick="toggleFaq(this)">
                <span class="text-white font-semibold">Can I become a reseller?</span>
                <svg class="w-5 h-5 text-slate-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>
              <div class="px-5 pb-5 text-slate-400 text-sm hidden">
                Yes! Anyone can register as a reseller and start earning commissions.
              </div>
            </div>
          
            <div class="bg-slate-900 rounded-2xl border border-white/10">
              <button class="w-full p-5 text-left flex items-center justify-between" onclick="toggleFaq(this)">
                <span class="text-white font-semibold">What payment methods are accepted?</span>
                <svg class="w-5 h-5 text-slate-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>
              <div class="px-5 pb-5 text-slate-400 text-sm hidden">
                We accept mobile money, bank transfer, and card payments via Paystack.
              </div>
            </div>
          
            <div class="bg-slate-900 rounded-2xl border border-white/10">
              <button class="w-full p-5 text-left flex items-center justify-between" onclick="toggleFaq(this)">
                <span class="text-white font-semibold">Is there a minimum top-up?</span>
                <svg class="w-5 h-5 text-slate-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>
              <div class="px-5 pb-5 text-slate-400 text-sm hidden">
                No, you can top up any amount you want to your wallet.
              </div>
            </div>
          
            <div class="bg-slate-900 rounded-2xl border border-white/10">
              <button class="w-full p-5 text-left flex items-center justify-between" onclick="toggleFaq(this)">
                <span class="text-white font-semibold">What if my order fails?</span>
                <svg class="w-5 h-5 text-slate-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>
              <div class="px-5 pb-5 text-slate-400 text-sm hidden">
                If your order fails, it will be automatically refunded to your wallet.
              </div>
            </div>
          
        </div>
      </div>
    </section>

    <!-- ── For Developers ─────────────────────────────────────────────────── -->
    <section class="py-20 bg-slate-900">
      <div class="max-w-6xl mx-auto px-4 sm:px-6">
        <div class="grid lg:grid-cols-2 gap-12 items-center">
          <div>
            <div
              class="inline-flex items-center gap-2 bg-pink-500/10 border border-pink-500/20 text-pink-400 text-xs font-semibold px-3 py-1.5 rounded-full mb-6"
            >
              🔌 REST API
            </div>
            <h2 class="text-3xl sm:text-4xl font-black mb-4">
              Built for developers
            </h2>
            <p class="text-slate-400 mb-6 leading-relaxed">
              Integrate data bundle purchases directly into your app, website,
              or bot. Simple REST API with your personal API key, JSON
              responses, and full documentation.
            </p>
            <ul class="space-y-3 mb-8">
              
                <li class="flex items-center gap-3 text-slate-300 text-sm">
                  <span
                    class="w-5 h-5 rounded-full bg-green-500/20 border border-green-500/30 flex items-center justify-center text-green-400 text-xs shrink-0"
                    >✓</span
                  >
                  Buy data bundles programmatically
                </li>
              
                <li class="flex items-center gap-3 text-slate-300 text-sm">
                  <span
                    class="w-5 h-5 rounded-full bg-green-500/20 border border-green-500/30 flex items-center justify-center text-green-400 text-xs shrink-0"
                    >✓</span
                  >
                  Check order status in real time
                </li>
              
                <li class="flex items-center gap-3 text-slate-300 text-sm">
                  <span
                    class="w-5 h-5 rounded-full bg-green-500/20 border border-green-500/30 flex items-center justify-center text-green-400 text-xs shrink-0"
                    >✓</span
                  >
                  Query your wallet balance
                </li>
              
                <li class="flex items-center gap-3 text-slate-300 text-sm">
                  <span
                    class="w-5 h-5 rounded-full bg-green-500/20 border border-green-500/30 flex items-center justify-center text-green-400 text-xs shrink-0"
                    >✓</span
                  >
                  Full transaction history
                </li>
              
            </ul>
            <a
              href="/login"
              class="inline-flex items-center gap-2 bg-pink-600 hover:bg-pink-500 text-white font-bold px-5 py-3 rounded-xl transition text-sm"
            >
              View API Docs →
            </a>
          </div>
          <!-- Code snippet -->
          <div
            class="bg-slate-950 rounded-2xl border border-white/10 overflow-hidden"
          >
            <div
              class="flex items-center gap-2 px-4 py-3 border-b border-white/10 bg-white/5"
            >
              <span class="w-3 h-3 rounded-full bg-red-500"></span>
              <span class="w-3 h-3 rounded-full bg-yellow-500"></span>
              <span class="w-3 h-3 rounded-full bg-green-500"></span>
              <span class="text-slate-400 text-xs ml-2 font-mono"
                >POST /api/v1/buy</span
              >
            </div>
            <pre
              class="p-5 text-xs font-mono leading-relaxed overflow-x-auto text-slate-300"
            ><span class="text-blue-400">POST</span> https://bestdataofferzone.shop/api/v1/buy
<span class="text-slate-500">X-API-KEY: YOUR_API_KEY_HERE</span>

{
  <span class="text-green-400">"network"</span>: <span class="text-amber-400">"MTN"</span>,
  <span class="text-green-400">"volume"</span>: <span class="text-amber-400">"1GB"</span>,
  <span class="text-green-400">"customer_number"</span>: <span class="text-amber-400">"0241234567"</span>
}

<span class="text-slate-500">// Response</span>
{
  <span class="text-green-400">"status"</span>: <span class="text-blue-400">1</span>,
  <span class="text-green-400">"message"</span>: <span class="text-amber-400">"Order placed"</span>,
  <span class="text-green-400">"reference"</span>: <span class="text-amber-400">"API_XXXX"</span>
}</pre>
          </div>
        </div>
      </div>
    </section>

    <!-- ── CTA ────────────────────────────────────────────────────────────── -->
    <section class="py-20 bg-gradient-to-br from-blue-900 to-slate-950">
      <div class="max-w-2xl mx-auto px-4 sm:px-6 text-center">
        <h2 class="text-3xl sm:text-4xl font-black mb-4">
          Ready to get started?
        </h2>
        <p class="text-slate-400 mb-8">
          Join hundreds of resellers already earning with <?= e(setting('brand_name')) ?>.
        </p>
        <div class="flex flex-wrap justify-center gap-3">
          <a
            href="/register"
            class="bg-blue-600 hover:bg-blue-500 text-white font-bold px-8 py-3 rounded-xl transition glow"
          >
            Create Free Account
          </a>
          <a
            href="/login"
            class="bg-white/10 hover:bg-white/20 text-white font-semibold px-8 py-3 rounded-xl transition border border-white/10"
          >
            Sign In
          </a>
        </div>
      </div>
    </section>

    <!-- ── Footer ─────────────────────────────────────────────────────────── -->
    <footer class="bg-slate-950 border-t border-white/5 py-10">
      <div class="max-w-6xl mx-auto px-4 sm:px-6">
        <div
          class="flex flex-col sm:flex-row items-center justify-between gap-4"
        >
          <div class="flex items-center gap-2">
            <img
              src="<?= e(setting('brand_logo_url') ?: '/assets/logo.png') ?>"
              alt="BDOZ"
              class="h-7 w-auto"
            />
            <span class="text-slate-400 text-sm"><?= e(setting('brand_name')) ?></span>
          </div>
          <div class="flex items-center gap-6 text-sm text-slate-500">
            <a href="/terms" class="hover:text-white transition">Terms</a>
            <a href="/privacy" class="hover:text-white transition">Privacy</a>
            <a href="/login" class="hover:text-white transition">Login</a>
            <a href="/register" class="hover:text-white transition">Register</a>
          </div>
        </div>
        <div class="mt-6 text-center text-slate-600 text-xs">
          &copy; <?= e(gmdate('Y')) ?> <?= e(setting('brand_name')) ?>. All rights reserved.
        </div>
      </div>
    </footer>

    <script>
      function toggleFaq(button) {
        const content = button.nextElementSibling;
        const icon = button.querySelector('svg');
        content.classList.toggle('hidden');
        icon.classList.toggle('rotate-180');
      }
    </script>

    
    <?php include BASE_PATH . '/views/partials/_christmas_music.php'; ?>
  </body>
</html>
