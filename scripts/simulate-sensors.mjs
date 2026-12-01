// Sends sensor readings to the ingestion API.
//
//   node scripts/simulate-sensors.mjs                     replay a temperature excursion
//   node scripts/simulate-sensors.mjs --mode live         one reading per interval, forever
//
// Options: --url, --key, --sensor, --interval (seconds, live mode)

import { setTimeout as sleep } from 'node:timers/promises';
import { parseArgs } from 'node:util';

const { values: options } = parseArgs({
    options: {
        url: { type: 'string', default: process.env.API_URL ?? 'http://127.0.0.1:8000' },
        key: { type: 'string', default: process.env.SENSOR_API_KEY ?? 'cck_demo_acme_sensor_key_for_local_use_only' },
        sensor: { type: 'string', default: 'fridge-01' },
        mode: { type: 'string', default: 'excursion' },
        interval: { type: 'string', default: '10' },
    },
});

async function send(value, time) {
    const reading = { sensor_id: options.sensor, value, timestamp: time.toISOString().replace(/\.\d{3}Z$/, 'Z') };

    const response = await fetch(`${options.url}/api/readings`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Api-Key': options.key },
        body: JSON.stringify(reading),
        signal: AbortSignal.timeout(10_000),
    });

    console.log(`${response.status} ${reading.sensor_id} ${reading.value} ${reading.timestamp}`);

    if (!response.ok) {
        console.log(await response.text());
    }
}

// Thirty minutes of history: normal, too warm for 15 minutes, then normal again.
// Includes one duplicate and two readings delivered out of order.
async function excursion() {
    const start = Date.now() - 30 * 60_000;
    const at = (minute) => new Date(start + minute * 60_000);
    const readings = [
        [0, 5.1], [3, 5.6], [6, 8.9], [9, 9.2], [15, 9.8], [12, 9.5],
        [15, 9.8], [18, 9.4], [24, 6.2], [21, 8.7], [27, 5.4], [30, 5.0],
    ];

    for (const [minute, value] of readings) {
        await send(value, at(minute));
        await sleep(500);
    }
}

async function live() {
    for (;;) {
        const warm = Math.random() < 0.2;
        const value = Number((warm ? 8.5 + Math.random() * 2 : 3 + Math.random() * 4).toFixed(2));

        await send(value, new Date()).catch((error) => console.error(error.message));
        await sleep(Number(options.interval) * 1000);
    }
}

await (options.mode === 'live' ? live() : excursion());
