// Receives an email from Cloudflare Email Routing and posts its text to the site.
import PostalMime from 'postal-mime';

const MAX_TEXT = 190_000;

const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ', rsquo: '’', lsquo: '‘', rdquo: '”', ldquo: '“', ndash: '–', mdash: '—', pound: '£', hellip: '…' };

// For emails that only have an HTML part. The text goes to a model and is shown escaped, so
// this only has to be readable.
export function htmlToText(html) {
    return html
        .replace(/<(style|script|head)\b[\s\S]*?<\/\1\s*>/gi, '')
        .replace(/<br\s*\/?>|<\/(p|div|tr|li|h[1-6]|table)\s*>/gi, '\n')
        .replace(/<[^>]*>/g, ' ')
        .replace(/&(#x?[0-9a-f]+|[a-z]+);/gi, (whole, name) => {
            if (name[0] !== '#') {
                return ENTITIES[name.toLowerCase()] ?? whole;
            }

            const code = /^#x/i.test(name) ? parseInt(name.slice(2), 16) : parseInt(name.slice(1), 10);

            return code > 0 && code <= 0x10ffff ? String.fromCodePoint(code) : ' ';
        })
        .replace(/[^\S\n]+/g, ' ')
        .replace(/ *\n */g, '\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

export function payload(email, envelopeFrom, fallbackId) {
    return {
        message_id: email.messageId || fallbackId,
        envelope_from: envelopeFrom || null,
        from: email.from?.address || null,
        subject: email.subject || '',
        text: (email.text?.trim() || htmlToText(email.html || '')).slice(0, MAX_TEXT),
        date: email.date || null,
        attachments: (email.attachments ?? []).filter((file) => file.disposition !== 'inline').length,
    };
}

export default {
    async email(message, env) {
        const email = await PostalMime.parse(message.raw);

        const response = await fetch(`${env.SITE_URL}/api/inbound/school-email`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                Authorization: `Bearer ${env.INBOUND_SECRET}`,
            },
            body: JSON.stringify(payload(email, message.from, crypto.randomUUID())),
        });

        // Throwing makes Cloudflare report the email as failed, so it is not lost quietly.
        if (!response.ok) {
            throw new Error(`The site answered ${response.status}`);
        }
    },
};
