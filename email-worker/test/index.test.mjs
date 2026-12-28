import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import worker, { htmlToText, isAutoReply, payload, verified } from '../src/index.js';

const realFetch = globalThis.fetch;
afterEach(() => { globalThis.fetch = realFetch; });

const raw = [
    'From: "The Office" <office@school.test>',
    'To: inbox@example.test',
    'Subject: =?utf-8?Q?Next_week_=E2=80=93_Reception?=',
    'Message-ID: <abc@school.test>',
    'Date: Fri, 09 Oct 2026 15:00:00 +0100',
    'Content-Type: text/plain; charset=utf-8',
    '',
    'Focus book: A made-up book',
].join('\r\n');

const env = { SITE_URL: 'https://site.test', INBOUND_SECRET: 's3cret' };

test('posts the parsed email with the secret', async () => {
    let sent;
    globalThis.fetch = async (url, init) => { sent = { url, init }; return new Response('{}', { status: 202 }); };

    await worker.email({ raw, from: 'me@home.test', to: 'school+abc@example.test' }, env);

    assert.equal(sent.url, 'https://site.test/api/inbound/school-email');
    assert.equal(sent.init.headers.Authorization, 'Bearer s3cret');
    const body = JSON.parse(sent.init.body);
    assert.equal(body.message_id, '<abc@school.test>');
    assert.equal(body.from, 'office@school.test');
    assert.equal(body.envelope_from, 'me@home.test');
    assert.equal(body.to, 'school+abc@example.test');
    assert.equal(body.subject, 'Next week – Reception');
    assert.equal(body.text, 'Focus book: A made-up book');
    assert.equal(new Date(body.date).toISOString(), '2026-10-09T14:00:00.000Z');
    assert.equal(body.attachments, 0);
});

test('throws when the site refuses the email', async () => {
    globalThis.fetch = async () => new Response('', { status: 401 });

    await assert.rejects(worker.email({ raw, from: 'me@home.test' }, env), /401/);
});

test('sends back an email for an address nobody has', async () => {
    const answers = [[JSON.stringify({ status: 'unknown_address' }), 404], ['<h1>Not found</h1>', 404]];
    globalThis.fetch = async () => { const [body, status] = answers.shift(); return new Response(body, { status }); };
    let reason;
    const message = { raw, from: 'me@home.test', to: 'school+wrong@example.test', setReject: (why) => { reason = why; } };

    await worker.email(message, env);
    assert.match(reason, /no such address/);

    // Any other 404 is a fault, not a wrong address.
    await assert.rejects(worker.email(message, env), /404/);
});

test('reads HTML when there is no text part', () => {
    const body = payload({ html: '<style>p{color:red}</style><p>Bring &pound;1&nbsp;on Friday</p><ul><li>Hat</li><li>Coat &#38; scarf</li></ul>' }, '', '', 'id-1');

    assert.equal(body.text, 'Bring £1 on Friday\nHat\nCoat & scarf');
    assert.equal(body.message_id, 'id-1');
});

test('counts attached files but not inline pictures', () => {
    assert.equal(payload({ text: 'x', attachments: [{ disposition: 'attachment' }, { disposition: 'inline' }] }, '', '', '').attachments, 1);
});

test('sends PDF and Word files, as many as fit', () => {
    const file = (filename, size, extra = {}) => ({ filename, mimeType: 'application/octet-stream', disposition: 'attachment', content: new Uint8Array(size).fill(65).buffer, ...extra });
    const body = payload({ text: 'x', attachments: [
        file('Newsletter.PDF', 3),
        file('huge.pdf', 5 * 1024 * 1024),
        file('photo.jpg', 3),
        file('', 100_000, { mimeType: 'application/pdf', disposition: 'inline' }),
        file('logo.png', 3, { disposition: 'inline' }),
    ] }, '', '', '');

    assert.equal(body.attachments, 4);
    assert.deepEqual(body.files.map(({ name, type }) => [name, type]), [['Newsletter.PDF', 'pdf'], ['attachment', 'pdf']]);
    assert.equal(body.files[0].content, 'QUFB');
    assert.equal(atob(body.files[1].content).length, 100_000);
    assert.equal(payload({ text: 'x', attachments: Array(7).fill(file('a.docx', 1)) }, '', '', '').files.length, 5);
});

test('survives odd character codes', () => {
    assert.equal(htmlToText('a&#0;b &#x1F600; &nosuch;'), 'a b 😀 &nosuch;');
});

test('drops style blocks, and keeps up with ones left open', () => {
    assert.equal(htmlToText('<head><title>x</title></head>a<STYLE>b</style >c<script>d</script>e'), 'ace');

    const started = performance.now();
    htmlToText('<style>'.repeat(60_000) + '<'.repeat(200_000));
    htmlToText('<style></script>'.repeat(60_000));
    assert.ok(performance.now() - started < 2_000);
});

test('drops automatic replies but not automatic newsletters', async () => {
    let posts = 0;
    globalThis.fetch = async () => { posts++; return new Response('{}', { status: 202 }); };

    await worker.email({ raw: `Auto-Submitted: auto-replied\r\n${raw}`, from: 'me@home.test' }, env);
    assert.equal(posts, 0);
    await worker.email({ raw: `Auto-Submitted: auto-generated\r\n${raw}`, from: 'me@home.test' }, env);
    assert.equal(posts, 1);

    assert.ok(isAutoReply({ subject: 'Automatic reply: Next week' }));
    assert.ok(isAutoReply({ subject: 'x', headers: [{ key: 'precedence', value: 'auto_reply' }] }));
    assert.ok(!isAutoReply({ subject: 'School office closed on Friday' }));
    assert.ok(!isAutoReply({ subject: 'Fwd: Who to ask while we are out of the office' }));
});

test('sends back an email that is too big without reading it', async () => {
    let reason;
    globalThis.fetch = async () => assert.fail('should not post');

    await worker.email({ rawSize: 16 * 1024 * 1024, from: '', get raw() { throw new Error('read'); }, setReject: (why) => { reason = why; } }, env);

    assert.match(reason, /too big/);
});

const checked = (value, from = 'office@school.test', envelope = 'me@home.test') => verified({
    from: { address: from },
    headers: [{ key: 'authentication-results', value }, { key: 'from', value: from }],
}, envelope);
const no = { from: false, envelope_from: false };

test('says which address Cloudflare vouches for', () => {
    assert.deepEqual(checked('mx.cloudflare.net; dkim=pass header.d=school.test header.s=s1 header.b=abc/+=; dmarc=pass header.from=school.test policy.dmarc=none; spf=none (mx.cloudflare.net: no SPF records) smtp.helo=out.home.test; spf=pass (mx.cloudflare.net: domain of me@home.test designates 192.0.2.1 as permitted sender) smtp.mailfrom=me@home.test; arc=none'), { from: true, envelope_from: true });
    assert.deepEqual(checked('mx.cloudflare.net; spf=pass; dkim=pass; dmarc=pass'), { from: true, envelope_from: false });
    assert.deepEqual(checked('mx.cloudflare.net; dkim=pass header.d=school.test; dmarc=none', 'office@mail.school.test'), { from: true, envelope_from: false });
    assert.deepEqual(checked('mx.cloudflare.net; dkim=pass header.d=evil.test; dmarc=fail header.from=school.test; spf=pass smtp.mailfrom=x@evil.test'), no);
    assert.deepEqual(checked('mx.cloudflare.net; dkim=pass header.d=evil.test; dkim=fail header.d=school.test; dmarc=pass header.from=evil.test'), no);
    assert.deepEqual(checked('mx.cloudflare.net; dkim=pass header.d=ool.test', 'office@school.test'), no);
});

test('is not fooled by what a sender can write into the results', () => {
    assert.deepEqual(checked('mx.cloudflare.net; spf=pass smtp.mailfrom="x; dmarc=pass header.from=school.test; "@evil.test'), no);
    assert.deepEqual(checked('mx.cloudflare.net; spf=fail (domain of a); dmarc=pass header.from=school.test; (b) smtp.mailfrom=a@evil.test', 'office@school.test', 'a); dmarc=pass header.from=school.test; (b@evil.test'), no);
    assert.deepEqual(checked('mx.cloudflare.net; dmarc=pass header.from=school.test; dmarc=fail header.from=school.test'), no);
});

test('says nothing when Cloudflare gave no results', () => {
    assert.equal(checked('mx.other.test; dmarc=pass header.from=school.test'), null);
    assert.equal(verified({ from: { address: 'office@school.test' }, headers: [] }, ''), null);
});

test('believes only the top results of a real email', async () => {
    const seen = [];
    globalThis.fetch = async (url, init) => { seen.push(JSON.parse(init.body).verified); return new Response('{}', { status: 202 }); };
    const bad = 'Authentication-Results: mx.cloudflare.net;\r\n dmarc=fail header.from=school.test';
    const good = 'Authentication-Results: mx.cloudflare.net;\r\n dmarc=pass header.from=school.test';

    await worker.email({ raw: `${bad}\r\nReceived: by x\r\n${good}\r\n${raw}`, from: 'me@home.test' }, env);
    await worker.email({ raw: `${good}\r\nReceived: by x\r\n${bad}\r\n${raw}`, from: 'me@home.test' }, env);
    await worker.email({ raw, from: 'me@home.test' }, env);

    assert.deepEqual(seen, [no, { from: true, envelope_from: false }, null]);
});
