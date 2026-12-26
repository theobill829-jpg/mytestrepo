const path = require('node:path');
const express = require('express');
const helmet = require('helmet');
const publicRoutes = require('./routes/public');
const adminRoutes = require('./routes/admin');

const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

// Plain text from the role form: blank lines split paragraphs, "- " makes a list.
function richText(text) {
  const out = [];
  let list = [];
  let para = [];
  const flush = () => {
    if (para.length) out.push(`<p>${para.join('<br>')}</p>`);
    if (list.length) out.push(`<ul>${list.map((item) => `<li>${item}</li>`).join('')}</ul>`);
    para = []; list = [];
  };
  for (const raw of String(text).split('\n')) {
    const line = escapeHtml(raw.trim());
    const bullet = line.match(/^[-*•]\s+(.*)/);
    if (!line) flush();
    else if (bullet) { if (para.length) flush(); list.push(bullet[1]); }
    else { if (list.length) flush(); para.push(line); }
  }
  flush();
  return out.join('');
}

function createApp({ pool, mailer, config }) {
  const app = express();
  app.set('trust proxy', 1); // the hosting's web server sits in front
  app.set('view engine', 'ejs');
  app.set('views', path.join(__dirname, '../views'));
  if (config.production) app.enable('view cache');
  app.locals.richText = richText;
  app.locals.config = config;

  app.use(helmet({
    contentSecurityPolicy: {
      directives: { 'upgrade-insecure-requests': config.production ? [] : null, 'frame-ancestors': ["'none'"] },
    },
    strictTransportSecurity: config.production,
    referrerPolicy: { policy: 'strict-origin-when-cross-origin' },
  }));
  app.use('/assets', express.static(path.join(__dirname, '../public'), { maxAge: config.production ? '1h' : 0 }));
  app.use(express.urlencoded({ extended: false, limit: '200kb' }));

  app.use('/admin', adminRoutes({ pool, mailer, config }));
  app.use(publicRoutes({ pool, mailer, config }));
  return app;
}

module.exports = { createApp };
