// Fills a LOCAL database with made-up roles and applicants, to try things out.
if (process.env.NODE_ENV === 'production') {
  console.error('Demo data is not allowed in production.');
  process.exit(1);
}
const config = require('../src/config').load(process.env);
const { createPool, migrate } = require('../src/db');
const roles = require('../src/roles');
const applications = require('../src/applications');

const ROLES = [
  { type: 'job', location: 'Amsterdam', remote: true, pay_en: '€2,900 to €3,600 per month', pay_nl: '€2.900 tot €3.600 per maand', title_en: 'Google Ads specialist', title_nl: 'Google Ads-specialist',
    work_en: 'You run search campaigns for our clients from first plan to monthly report.\n\n- Set up and adjust campaigns\n- Talk to clients directly\n- Test ad copy every week', work_nl: 'Je beheert zoekcampagnes voor onze klanten, van eerste plan tot maandrapport.\n\n- Campagnes opzetten en bijsturen\n- Rechtstreeks met klanten praten\n- Elke week advertentieteksten testen',
    wants_en: '- Two years of hands-on Google Ads work\n- Clear written English\n- Curious about why numbers move', wants_nl: '- Twee jaar praktijkervaring met Google Ads\n- Helder geschreven Nederlands\n- Nieuwsgierig waarom cijfers bewegen',
    question1_en: 'Which campaign are you proudest of, and why?', question1_nl: 'Op welke campagne ben je het meest trots, en waarom?', question2_en: '', question2_nl: '' },
  { type: 'freelance', location: '', remote: true, pay_en: '€55 to €70 per hour', pay_nl: '€55 tot €70 per uur', title_en: 'WordPress developer', title_nl: 'WordPress-developer',
    work_en: 'You build and maintain client sites, a few days a month.', work_nl: 'Je bouwt en onderhoudt sites voor klanten, een paar dagen per maand.', wants_en: '- Custom themes without page builders', wants_nl: '- Eigen thema\'s zonder pagebuilders',
    question1_en: '', question1_nl: '', question2_en: '', question2_nl: '' },
  { type: 'internship', location: 'Rotterdam', remote: false, pay_en: '€500 per month', pay_nl: '', title_en: 'Social media intern', title_nl: '',
    work_en: 'You plan and make posts for two clients.', work_nl: '', wants_en: '- Studying marketing or media', wants_nl: '',
    question1_en: '', question1_nl: '', question2_en: '', question2_nl: '' },
];
const PEOPLE = [['Demo Applicant One', 'new'], ['Demo Applicant Two', 'new'], ['Demo Applicant Three', 'reviewing'], ['Demo Applicant Four', 'interview'], ['Demo Applicant Five', 'offer'], ['Demo Applicant Six', 'rejected']];

(async () => {
  const pool = createPool(config.db);
  await migrate(pool);
  if ((await roles.listAll(pool)).length) throw new Error('This database already has roles; demo data was not added.');
  const ids = [];
  for (const role of ROLES) { const id = await roles.create(pool, role); await roles.open(pool, id); ids.push(id); }
  for (const [i, [name, stage]] of PEOPLE.entries()) {
    const role = roles.localize(await roles.get(pool, ids[i % ids.length]), 'en');
    const id = await applications.create(pool, {
      role, lang: 'en', key: require('node:crypto').randomUUID(), portfolio: 'https://example.com/work',
      values: { name, email: `applicant${i + 1}@example.com`, phone: '+31 6 00000000', answer1: 'A made-up answer for the demo.', answer2: '', keep_year: i % 2 === 0 },
      cv: { filename: 'cv.pdf', mime: 'application/pdf', data: Buffer.from('%PDF-1.4\n%demo\n') },
    });
    await pool.query('UPDATE applications SET stage = ? WHERE id = ?', [stage, id]);
  }
  await pool.end();
  console.log('Demo data added.');
})().catch((err) => { console.error(err.message); process.exit(1); });
