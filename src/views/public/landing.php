<?php /** Marketing landing page for the instance (toggle in Admin → Settings). Copy uses the white-label app name. */
$app = setting('app_name', 'Constituent'); ?>
<section class="hero">
  <p class="eyebrow">Customer feedback for small business</p>
  <h1>Hear every customer.<br><span>Act on what matters.</span></h1>
  <p class="hero__sub"><?= e($app) ?> turns two-tap micro-surveys into sentiment, themes and alerts — so you can fix problems before they become one-star reviews.</p>
  <div class="row row--center">
    <?php if (setting('allow_signup') === '1'): ?><a class="btn btn--primary btn--lg" href="<?= url('register') ?>">Get started</a><?php endif; ?>
    <a class="btn btn--ghost btn--lg" href="<?= url('login') ?>">Sign in</a>
  </div>

  <div class="mock" aria-hidden="true">
    <div class="mock__frame">
      <div class="mock__kpis">
        <div><span>Responses</span><strong>1,284</strong><em class="up">▲ 18%</em></div>
        <div><span>Sentiment</span><strong>78</strong><em class="up">▲ 6 pts</em></div>
        <div><span>CSAT</span><strong>91%</strong><em class="up">▲ 3 pts</em></div>
        <div><span>NPS</span><strong>62</strong><em class="up">▲ 9 pts</em></div>
      </div>
      <div class="mock__row">
        <div class="mock__chart"><svg viewBox="0 0 300 120" preserveAspectRatio="none"><defs><linearGradient id="lg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="var(--accent)" stop-opacity=".28"/><stop offset="1" stop-color="var(--accent)" stop-opacity="0"/></linearGradient></defs><path d="M0 90 C30 80 50 85 75 70 S120 60 150 52 S210 40 240 30 S280 26 300 18 V120 H0Z" fill="url(#lg)"/><path d="M0 90 C30 80 50 85 75 70 S120 60 150 52 S210 40 240 30 S280 26 300 18" fill="none" stroke="var(--accent)" stroke-width="2.5"/></svg></div>
        <div class="mock__bars">
          <?php foreach ([['Counter QR', 92], ['Email', 80], ['SMS', 74], ['Website', 52], ['Kiosk', 38]] as [$l, $w]): ?>
            <div><span><?= $l ?></span><i style="width:<?= $w ?>%"></i></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="dark" id="how">
  <div class="dark__inner">
    <p class="eyebrow eyebrow--light">How it works</p>
    <ol class="numbered numbered--dark">
      <li><span class="numbered__n">01</span><div><h3>Listen better</h3><p>Collect feedback everywhere customers are — counter QR codes, one-tap email and SMS stars, your website and in-store kiosks — all in one inbox.</p></div></li>
      <li><span class="numbered__n">02</span><div><h3>Move faster</h3><p>Every response is scored for sentiment the moment it arrives. Low scores trigger instant alerts, and you can ask your feedback questions in plain English.</p></div></li>
      <li><span class="numbered__n">03</span><div><h3>Build evidence</h3><p>See themes ranked by impact, compare staff and locations, and turn happy customers into public reviews and testimonials.</p></div></li>
    </ol>
  </div>
</section>

<section class="features" id="features">
  <h2>Everything a small business needs.<br><span class="muted">Nothing it doesn’t.</span></h2>
  <div class="features__grid">
    <?php foreach ([
        ['smile', 'Two-question micro-surveys', 'One score plus one “why” that adapts to the answer. Short forms get honest answers.'],
        ['bolt', 'One-tap capture', 'Put the first question in your email or text. A single tap records the score — even if they close the page.'],
        ['sparkle', 'Automatic sentiment', 'Every comment scored and themed: staff, speed, price, quality, cleanliness and more.'],
        ['alert', 'Save-the-customer alerts', 'Email, Slack or Discord pings for unhappy customers, with a 24-hour response clock.'],
        ['star', 'Review routing', 'Invite happy customers to Google or Yelp, keep criticism private to fix — compliant by design.'],
        ['qr', 'Print-ready QR signs', 'Tag each code by table, register or location and compare them side by side.'],
        ['message', 'Ask your feedback', '“Why are customers unhappy this month?” Answers backed by real quotes.'],
        ['download', 'Export & webhooks', 'CSV, Excel, JSON and a signed webhook for Zapier, Sheets or your CRM.'],
    ] as [$ic, $t, $d]): ?>
      <div class="feature"><span class="feature__icon"><?= icon($ic) ?></span><h3><?= e($t) ?></h3><p class="muted"><?= e($d) ?></p></div>
    <?php endforeach; ?>
  </div>
</section>

<section class="cta">
  <h2>Start listening today.</h2>
  <p class="muted">No apps to install. Customers never need an account.</p>
  <div class="row row--center">
    <?php if (setting('allow_signup') === '1'): ?><a class="btn btn--primary btn--lg" href="<?= url('register') ?>">Create your workspace</a><?php endif; ?>
    <a class="btn btn--ghost btn--lg" href="<?= url('login') ?>">Sign in</a>
  </div>
</section>
