@extends('layouts.frontend')

@section('title', 'Privacy Policy - Loku Kade')

@section('styles')
  <style>
    .legal-content {
      padding: 160px 0 100px;
    }
    .legal-card {
      background: var(--neutral-white);
      border: 1px solid var(--neutral-border);
      border-radius: var(--border-radius-lg);
      padding: 3rem;
      box-shadow: var(--shadow-md);
    }
    .legal-card h1 {
      font-size: 2.8rem;
      color: var(--primary-base);
      margin-bottom: 1.5rem;
      border-bottom: 2px solid var(--neutral-border);
      padding-bottom: 1rem;
    }
    .legal-card h2 {
      font-size: 1.5rem;
      color: var(--primary-base);
      margin-top: 2rem;
      margin-bottom: 1rem;
    }
    .legal-card p, .legal-card li {
      font-size: 1.05rem;
      color: var(--neutral-dark);
      line-height: 1.8;
      margin-bottom: 1.2rem;
    }
    .legal-card ul {
      margin-left: 1.5rem;
      margin-bottom: 1.5rem;
    }
    .legal-card .last-updated {
      font-size: 0.9rem;
      color: var(--neutral-muted);
      margin-bottom: 2rem;
      display: block;
    }
  </style>
@endsection

@section('content')
  <!-- --- LEGAL CONTENT SECTION --- -->
  <main class="legal-content">
    <div class="container">
      <div class="legal-card">
        <h1>Privacy Policy</h1>
        <span class="last-updated">Last Updated: December 9, 2026</span>
        
        <p>At <strong>Loku Kade</strong> (<a href="https://lokukade.lk">https://lokukade.lk</a>), we value and respect your privacy. This Privacy Policy explains how we collect, use, store, and protect your personal information when you visit our website, create an account, sign in with Google, place an order, or communicate with us via WhatsApp or email.</p>
        
        <h2>1. Information We Collect</h2>
        <p>We collect only the personal information necessary to provide our e-commerce services and fulfill your orders:</p>
        <ul>
          <li><strong>Account &amp; Identity Data</strong>: Full name (first and last name) and email address provided during registration or retrieved when you choose to sign in using Google Sign-In.</li>
          <li><strong>Google Authentication Data</strong>: When you authenticate via Google OAuth 2.0, we request access only to your basic profile scopes (<code>openid</code>, <code>email</code>, and <code>profile</code>) to obtain your name, email address, and unique Google account identifier. We do not access your contacts, Drive files, Gmail messages, or other Google services.</li>
          <li><strong>Contact &amp; Delivery Data</strong>: Delivery address, city/billing address, primary and secondary phone numbers, and WhatsApp contact details.</li>
          <li><strong>Transaction &amp; Order Data</strong>: Products ordered, payment method (Cash on Delivery or Online Transfer receipt details), order status, and courier tracking information.</li>
        </ul>
        
        <h2>2. How We Use Your Information</h2>
        <p>We use your personal data strictly to operate Loku Kade and deliver your orders, specifically to:</p>
        <ul>
          <li>Create, authenticate, and manage your Loku Kade customer account (including Google Sign-In and password recovery OTP emails).</li>
          <li>Verify, confirm, pack, and dispatch your orders.</li>
          <li>Send transactional order confirmation, dispatch, delivery, cancellation, and review request emails.</li>
          <li>Share required delivery details with trusted Sri Lankan courier partners (such as CityPak and DEX) solely to complete doorstep delivery.</li>
          <li>Provide customer support via WhatsApp and email.</li>
        </ul>

        <h2>3. Google API Services User Data &amp; Third-Party Sharing</h2>
        <p>We do not sell, rent, or trade your personal information or Google user data to any third parties or advertisers. Information obtained through Google Sign-In is used exclusively for user authentication and maintaining your Loku Kade account profile. We share only the minimum necessary delivery details (recipient name, address, and contact number) with logistics partners strictly to fulfill shipping.</p>

        <h2>4. Data Storage, Security &amp; Retention</h2>
        <p>We store account and transactional records securely on protected servers with HTTPS encryption, hashed passwords, and restricted administrative access. We retain your account and order information for as long as your account remains active or as required for legitimate business, tax, and warranty support purposes.</p>

        <h2>5. Chat Data &amp; Communication on WhatsApp</h2>
        <p>When you use our WhatsApp messaging option to place an order or request assistance, your communication is processed through WhatsApp's platform. We retain relevant inquiry details solely to assist with order follow-ups and customer support.</p>

        <h2>6. Cookies &amp; Web Analytics</h2>
        <p>We use essential session cookies to keep you signed in and preserve your shopping cart, along with basic analytics and Meta Pixel event measurement to understand storefront performance and improve our service. You can manage or disable cookies in your browser settings at any time.</p>

        <h2>7. Your Rights &amp; Data Deletion</h2>
        <p>You have the right to access, update, or request deletion of your personal data and Loku Kade account at any time. You may also revoke Loku Kade's access to your Google account directly from your Google Account Security settings. To request account or data deletion, please contact us using the details below.</p>

        <h2>8. Contact Us</h2>
        <p>If you have any questions about this Privacy Policy or how your data is handled, please contact Loku Kade:</p>
        <ul>
          <li><strong>Email</strong>: <a href="mailto:info@lokukade.lk">info@lokukade.lk</a></li>
          <li><strong>WhatsApp / Phone</strong>: <a href="tel:0706050500">070 60 50 500</a></li>
          <li><strong>Website</strong>: <a href="https://lokukade.lk">https://lokukade.lk</a></li>
          <li><strong>Location</strong>: Loku Kade, Polonnaruwa, Sri Lanka</li>
        </ul>
      </div>
    </div>
  </main>
@endsection
