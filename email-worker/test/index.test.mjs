import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import worker, { htmlToText, payload } from '../src/index.js';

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

    await worker.email({ raw, from: 'me@home.test' }, env);

    assert.equal(sent.url, 'https://site.test/api/inbound/school-email');
    assert.equal(sent.init.headers.Authorization, 'Bearer s3cret');
    const body = JSON.parse(sent.init.body);
    assert.equal(body.message_id, '<abc@school.test>');
    assert.equal(body.from, 'office@school.test');
    assert.equal(body.envelope_from, 'me@home.test');
    assert.equal(body.subject, 'Next week – Reception');
    assert.equal(body.text, 'Focus book: A made-up book');
    assert.equal(new Date(body.date).toISOString(), '2026-10-09T14:00:00.000Z');
    assert.equal(body.attachments, 0);
});

test('throws when the site refuses the email', async () => {
    globalThis.fetch = async () => new Response('', { status: 401 });

    await assert.rejects(worker.email({ raw, from: 'me@home.test' }, env), /401/);
});

test('reads HTML when there is no text part', () => {
    const body = payload({ html: '<style>p{color:red}</style><p>Bring &pound;1&nbsp;on Friday</p><ul><li>Hat</li><li>Coat &#38; scarf</li></ul>' }, '', 'id-1');

    assert.equal(body.text, 'Bring £1 on Friday\nHat\nCoat & scarf');
    assert.equal(body.message_id, 'id-1');
});

test('counts attached files but not inline pictures', () => {
    assert.equal(payload({ text: 'x', attachments: [{ disposition: 'attachment' }, { disposition: 'inline' }] }, '', '').attachments, 1);
});

test('survives odd character codes', () => {
    assert.equal(htmlToText('a&#0;b &#x1F600; &nosuch;'), 'a b 😀 &nosuch;');
});
