// Mock webhook receiver: verifies the HMAC signature and removes duplicates.
//
//   node scripts/webhook-receiver.mjs --port 9000 --fail-first 2
//
// --fail-first N  answer 500 to the first N attempts of every event (shows retries)
// --delay MS      wait before answering (use more than 5000 to force a timeout)
// --secret S      signing secret of the endpoint

import { createHmac, timingSafeEqual } from 'node:crypto';
import { createServer } from 'node:http';
import { setTimeout as sleep } from 'node:timers/promises';
import { parseArgs } from 'node:util';

const { values: options } = parseArgs({
    options: {
        host: { type: 'string', default: process.env.HOST ?? '127.0.0.1' },
        port: { type: 'string', default: process.env.PORT ?? '9000' },
        secret: { type: 'string', default: process.env.WEBHOOK_SECRET ?? 'whsec_demo_secret_for_local_use_only' },
        'fail-first': { type: 'string', default: process.env.FAIL_FIRST ?? '0' },
        delay: { type: 'string', default: process.env.DELAY_MS ?? '0' },
    },
});

const attempts = new Map();
const processed = new Set();
const MAX_BODY_BYTES = 64 * 1024;

function isValidSignature(body, signature) {
    const expected = createHmac('sha256', options.secret).update(body).digest();
    const received = Buffer.from(signature ?? '', 'hex');

    return received.length === expected.length && timingSafeEqual(received, expected);
}

const server = createServer(async (request, response) => {
    const reply = (status, message) => {
        response.writeHead(status, { 'Content-Type': 'application/json' });
        response.end(JSON.stringify({ message }));
    };

    if (request.method !== 'POST') {
        return reply(405, 'Only POST is accepted.');
    }

    const chunks = [];
    let size = 0;

    for await (const chunk of request) {
        size += chunk.length;

        if (size > MAX_BODY_BYTES) {
            return reply(413, 'Body too large.');
        }

        chunks.push(chunk);
    }

    const body = Buffer.concat(chunks);

    if (!isValidSignature(body, request.headers['x-signature'])) {
        console.log(`REJECTED ${request.url}: invalid signature`);

        return reply(401, 'Invalid signature.');
    }

    const eventId = request.headers['x-event-id'];
    const attempt = (attempts.get(eventId) ?? 0) + 1;
    attempts.set(eventId, attempt);

    await sleep(Number(options.delay));

    if (attempt <= Number(options['fail-first'])) {
        console.log(`FAILING  ${eventId} attempt ${attempt} (simulated 500)`);

        return reply(500, 'Simulated failure.');
    }

    if (processed.has(eventId)) {
        console.log(`DUPLICATE ${eventId} ignored`);

        return reply(200, 'Duplicate ignored.');
    }

    processed.add(eventId);

    const event = JSON.parse(body);
    console.log(`ACCEPTED ${eventId} attempt ${attempt} ${request.url} ${event.type}`, event.data);

    return reply(200, 'Accepted.');
});

server.listen(Number(options.port), options.host, () => {
    console.log(`Webhook receiver listening on http://${options.host}:${options.port}`);
});
