// The pages CI sends to Percy. They show the sample data in db/seeds.
const BASE_URL = 'http://127.0.0.1:8080';

// PHP's built-in server gives /user/login to user/index.php, so name Laravel's front controller
const LOGIN_PATH = '/laravel.php/user/login';

const publicPages = [
  { name: 'Homepage', url: '/' },
  { name: 'Representatives', url: '/mps' },
  { name: 'Representative', url: '/mp/anthony_albanese/grayndler' },
  { name: 'Senators', url: '/senators' },
  { name: 'Senator', url: '/senator/wendy_askew/tasmania' },
  { name: 'Debates for a day', url: '/debates/?d=2023-06-01' },
  { name: 'Debate', url: '/debates/?id=2023-06-01.100.1' },
  { name: 'State parliaments', url: '/states' },
  { name: 'Search tips', url: '/search/' },
  // pop=1 keeps these searches out of the log, which feeds the popular searches on other pages
  { name: 'Search results', url: '/search/?s=climate&pop=1' },
  { name: 'Search, who says this the most', url: '/search/?s=climate&o=p&pop=1' },
  { name: 'Email alerts', url: '/alert/' },
  { name: 'Log in', url: LOGIN_PATH },
  { name: 'Join', url: '/user/?pg=join' },
  // Pending Joiner in db/seeds/data/users.csv hasn't confirmed their address
  { name: 'Confirm your email address', url: '/user/confirm/?t=3-demoregtoken000000000003' },
  { name: 'API', url: '/api/' },
  { name: 'Help', url: '/help/' },
  { name: 'Contact', url: '/contact/' },
];

// Made by .github/scripts/save-alert-emails.sh, one for each sample address in db/seeds/data/alerts.csv
const alertEmails = [
  { name: 'Alert email, with an account', address: 'user' },
  { name: 'Alert email, three speeches', address: 'three-speeches' },
  { name: 'Alert email, many speeches', address: 'many-speeches' },
  { name: 'Alert email, a person and a word', address: 'person-and-word' },
  { name: 'Alert email, a person and a word, many speeches', address: 'person-and-word-more' },
  { name: 'Alert email, a phrase', address: 'phrase' },
  { name: 'Alert email, both chambers', address: 'both-chambers' },
  { name: 'Alert email, a speech with no speaker', address: 'no-speaker' },
  { name: 'Alert email, many alerts', address: 'many-alerts' },
].flatMap(({ name, address }) => [
  { name, url: `/percy/${address}@example.test.html` },
  { name: `New design: ${name}`, url: `/percy/new-${address}@example.test.html` },
]).concat({ name: 'New design: Alert email, plain text', url: '/percy/new-text-user@example.test.html' });

// Signs in as someone from db/seeds/data/users.csv, and returns Percy options that open a page as them
async function signedInAs(email) {
  const response = await fetch(BASE_URL + LOGIN_PATH, {
    method: 'POST',
    body: new URLSearchParams({ email, password: 'password' }),
    redirect: 'manual',
  });
  const Cookie = response.headers.getSetCookie().map((cookie) => cookie.split(';')[0]).join('; ');

  // A failed sign-in also sets a cookie, so check that the account page is theirs
  const account = await fetch(`${BASE_URL}/account`, { headers: { Cookie } });
  if (!(await account.text()).includes(email)) {
    throw new Error(`Could not sign in as ${email}`);
  }

  return { discovery: { requestHeaders: { Cookie } } };
}

module.exports = async () => {
  const withoutAlerts = await signedInAs('mod@example.test');
  const withAlerts = await signedInAs('user@example.test');

  return {
    baseUrl: BASE_URL,
    snapshots: [
      ...publicPages,
      ...alertEmails,
      { name: 'Your details, no alerts', url: '/account', ...withoutAlerts },
      { name: 'Your details, with alerts', url: '/account', ...withAlerts },
      { name: 'Your API keys', url: '/account/api-keys', ...withAlerts },
    ],
  };
};
