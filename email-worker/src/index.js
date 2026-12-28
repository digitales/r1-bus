// Receives an email from Cloudflare Email Routing and posts its text to the site.
import PostalMime from 'postal-mime';

const MAX_TEXT = 190_000;
const MAX_HTML = 1_000_000;
const MAX_BYTES = 15 * 1024 * 1024;

// The kinds of attachment the site can read. Base64 makes them a third bigger on the way.
const FILE_TYPES = { pdf: 'application/pdf', docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' };
const MAX_FILES = 5;
const MAX_FILE_BYTES = 4 * 1024 * 1024;

const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ', rsquo: '’', lsquo: '‘', rdquo: '”', ldquo: '“', ndash: '–', mdash: '—', pound: '£', hellip: '…' };

// Without a pattern that spans the whole block, which takes minutes on a long email with
// many blocks left open.
function withoutBlocks(html) {
    const open = /<(style|script|head)\b/gi;
    const unclosed = new Set();
    let kept = '';
    let from = 0;

    for (let match; (match = open.exec(html)); ) {
        const tag = match[1].toLowerCase();

        if (unclosed.has(tag)) {
            continue;
        }

        const close = new RegExp(`</${tag}\\s*>`, 'gi');
        close.lastIndex = open.lastIndex;

        if (!close.test(html)) {
            unclosed.add(tag);
            continue;
        }

        kept += html.slice(from, match.index);
        from = open.lastIndex = close.lastIndex;
    }

    return kept + html.slice(from);
}

// For emails that only have an HTML part. The text goes to a model and is shown escaped, so
// this only has to be readable.
export function htmlToText(html) {
    return withoutBlocks(html.slice(0, MAX_HTML))
        .replace(/<br\s*\/?>|<\/(p|div|tr|li|h[1-6]|table)\s*>/gi, '\n')
        .replace(/<[^<>]*>/g, ' ')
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

const domainOf = (address) => (address || '').toLowerCase().split('@').at(-1);
const within = (domain, parent) => Boolean(parent) && (domain === parent || domain.endsWith(`.${parent}`));

// Which of the two addresses Cloudflare vouches for, or null when it did not say. The
// sender writes much of what the header repeats, so anything unusual in it counts as no.
export function verified(email, envelopeFrom) {
    const headers = email.headers ?? [];
    // Cloudflare puts its own first. Any further down came with the email.
    const header = headers.find(({ key }) => key === 'authentication-results')?.value ?? '';
    const [server, ...parts] = header.replace(/\([^()]*\)/g, ' ').split(';').map((part) => part.trim().toLowerCase());

    if (server !== 'mx.cloudflare.net') {
        return null;
    }

    const nobody = { from: false, envelope_from: false };
    const plain = /^[\w.!#$%&'*+/=?^`{|}~-]*@?[a-z0-9.-]*$/i.test(envelopeFrom || '');

    if (!plain || /["\\]/.test(header) || parts.some((part) => /[()]/.test(part)) || headers.filter(({ key }) => key === 'from').length !== 1) {
        return nobody;
    }

    const results = parts.map((part) => {
        const [result, ...properties] = part.split(/\s+/);

        return { result, ...Object.fromEntries(properties.map((property) => property.split(/=(.*)/s).slice(0, 2))) };
    });
    const only = (method) => {
        const found = results.filter(({ result }) => result.startsWith(`${method}=`));

        return found.length === 1 ? found[0] : null;
    };

    const from = domainOf(email.from?.address);
    const dmarc = only('dmarc');
    const signed = results.some((entry) => entry.result === 'dkim=pass' && within(from, entry['header.d']) && entry['header.d'].includes('.'));
    const passed = results.some((entry) => entry.result === 'spf=pass' && domainOf(entry['smtp.mailfrom']) === domainOf(envelopeFrom));

    return {
        from: from !== '' && (signed || (dmarc?.result === 'dmarc=pass' && (dmarc['header.from'] ?? from) === from)),
        envelope_from: Boolean(envelopeFrom) && passed,
    };
}

// Out-of-office answers and the like. "auto-generated" is let through, because school
// mailing systems put it on real newsletters.
export function isAutoReply(email) {
    const header = (name) => (email.headers ?? []).find(({ key }) => key === name)?.value.trim().toLowerCase() ?? '';

    return header('auto-submitted').startsWith('auto-replied')
        || header('precedence') === 'auto_reply'
        || /^\s*(automatic reply|auto[- ]?reply|out of (the )?office)\b/i.test(email.subject ?? '');
}

const typeOf = ({ filename, mimeType }) => Object.keys(FILE_TYPES)
    .find((type) => mimeType === FILE_TYPES[type] || (filename ?? '').toLowerCase().endsWith(`.${type}`));

function base64(content) {
    const bytes = new Uint8Array(content);
    let binary = '';

    // In pieces, because a call takes only so many arguments.
    for (let start = 0; start < bytes.length; start += 0x8000) {
        binary += String.fromCharCode(...bytes.subarray(start, start + 0x8000));
    }

    return btoa(binary);
}

// The PDF and Word files, as many as fit. The limit is on all of them together.
function readable(attachments) {
    const files = [];
    let room = MAX_FILE_BYTES;

    for (const file of attachments) {
        const size = file.content?.byteLength ?? 0;

        if (typeOf(file) && size > 0 && size <= room && files.length < MAX_FILES) {
            room -= size;
            files.push({ name: (file.filename || 'attachment').slice(0, 200), type: typeOf(file), content: base64(file.content) });
        }
    }

    return files;
}

export function payload(email, envelopeFrom, envelopeTo, fallbackId) {
    return {
        message_id: email.messageId || fallbackId,
        // The address it was really sent to, which says whose it is. The To header may name anyone.
        to: envelopeTo || null,
        envelope_from: envelopeFrom || null,
        from: email.from?.address || null,
        subject: email.subject || '',
        text: (email.text?.trim() || htmlToText(email.html || '')).slice(0, MAX_TEXT),
        date: email.date || null,
        verified: verified(email, envelopeFrom),
        // Some mail apps call every attachment inline, so only pictures and the like are left out for it.
        attachments: (email.attachments ?? []).filter((file) => file.disposition !== 'inline' || typeOf(file)).length,
        files: readable(email.attachments ?? []),
    };
}

export default {
    async email(message, env) {
        if (message.rawSize > MAX_BYTES) {
            message.setReject('This email is too big. Send it without its attachments.');

            return;
        }

        const email = await PostalMime.parse(message.raw);

        if (isAutoReply(email)) {
            return;
        }

        const response = await fetch(`${env.SITE_URL}/api/inbound/school-email`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                Authorization: `Bearer ${env.INBOUND_SECRET}`,
            },
            body: JSON.stringify(payload(email, message.from, message.to, crypto.randomUUID())),
        });

        // Told apart from any other 404, so a wrong SITE_URL is not taken for a wrong address.
        if (response.status === 404 && (await response.json().catch(() => null))?.status === 'unknown_address') {
            message.setReject('There is no such address.');

            return;
        }

        // Throwing makes Cloudflare report the email as failed, so it is not lost quietly.
        if (!response.ok) {
            throw new Error(`The site answered ${response.status}`);
        }
    },
};
