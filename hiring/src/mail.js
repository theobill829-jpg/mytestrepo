const nodemailer = require('nodemailer');

function createMailer(mail) {
  if (!mail.host || !mail.from) {
    return { ready: false, verify: async () => {}, send: async () => { throw new Error('Email is not set up yet'); } };
  }
  const transport = nodemailer.createTransport({
    host: mail.host, port: mail.port, secure: mail.port === 465, requireTLS: mail.port !== 465,
    auth: mail.user ? { user: mail.user, pass: mail.password } : undefined,
    connectionTimeout: 10000, greetingTimeout: 10000, socketTimeout: 20000,
  });
  return {
    ready: true,
    verify: () => transport.verify(),
    send: ({ to, subject, text, replyTo }) => transport.sendMail({
      from: { name: 'TBZ Ads Agency', address: mail.from }, to: { name: '', address: to }, replyTo, subject, text,
    }),
  };
}

const SIGN_OFF = { en: '\n\nKind regards,\nTBZ Ads Agency', nl: '\n\nMet vriendelijke groet,\nTBZ Ads Agency' };

const received = {
  en: {
    subject: 'We received your application: {role}',
    body: 'Hi {name},\n\nThanks for applying for {role}. Your application and CV reached us.\n\nWant us to delete your details? Reply to this email and we will.',
  },
  nl: {
    subject: 'We hebben je sollicitatie ontvangen: {role}',
    body: 'Hoi {name},\n\nBedankt voor je sollicitatie op {role}. Je gegevens en cv zijn goed aangekomen.\n\nWil je dat we je gegevens verwijderen? Beantwoord deze mail en we doen het.',
  },
};

// Starting points. The agency edits the text before sending.
const TEMPLATES = {
  interview: {
    label: 'Invite to interview',
    en: { subject: 'Interview for {role}', body: 'Hi {name},\n\nWe liked your application for {role} and would like to talk with you.\n\nWhich of these times suits you?\n- [time 1]\n- [time 2]\n- [time 3]' },
    nl: { subject: 'Gesprek over {role}', body: 'Hoi {name},\n\nJe sollicitatie op {role} sprak ons aan en we willen je graag spreken.\n\nWelk moment komt jou uit?\n- [moment 1]\n- [moment 2]\n- [moment 3]' },
  },
  question: {
    label: 'Ask for more information',
    en: { subject: 'A question about your application: {role}', body: 'Hi {name},\n\nThanks for applying for {role}. Before we go further, we have a question:\n\n[your question]' },
    nl: { subject: 'Een vraag over je sollicitatie: {role}', body: 'Hoi {name},\n\nBedankt voor je sollicitatie op {role}. Voor we verdergaan hebben we een vraag:\n\n[je vraag]' },
  },
  offer: {
    label: 'Make an offer',
    en: { subject: 'We would like to work with you: {role}', body: 'Hi {name},\n\nWe would like to offer you {role}.\n\n[pay, hours and start date]\n\nLet us know if you have questions.' },
    nl: { subject: 'We willen graag met je werken: {role}', body: 'Hoi {name},\n\nWe willen je graag {role} aanbieden.\n\n[salaris, uren en startdatum]\n\nLaat het ons weten als je vragen hebt.' },
  },
  rejection: {
    label: 'Say no',
    en: { subject: 'Your application for {role}', body: 'Hi {name},\n\nThank you for the time you put into applying for {role}. We have decided not to go ahead with your application.\n\nWe wish you well in your search.' },
    nl: { subject: 'Je sollicitatie op {role}', body: 'Hoi {name},\n\nBedankt voor de tijd die je in je sollicitatie op {role} hebt gestoken. We hebben besloten niet met je verder te gaan.\n\nWe wensen je veel succes met zoeken.' },
  },
};

function fill(template, lang, { name, role }) {
  const values = { name, role };
  const replace = (text) => text.replace(/\{(name|role)\}/g, (_, key) => values[key]);
  return { subject: replace(template[lang].subject), body: replace(template[lang].body) + SIGN_OFF[lang] };
}

module.exports = { createMailer, received, TEMPLATES, fill };
