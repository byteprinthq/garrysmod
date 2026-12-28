// node tests/here.mjs: the question behind the menu entry, run with the real query library.
import { answered, hereQuery } from '../src/here.ts';
import { listed } from '../src/listed.ts';
import { updateOf } from '../src/update.ts';

// Without a window the library takes this for a server and never asks on an interval.
globalThis.window = globalThis;
const { QueryClient, QueryObserver } = await import('../../node_modules/@tanstack/query-core/build/modern/index.js');

let asked = 0;
let wrong = 0;
const is = (what, want, got) => {
    asked++;
    if (JSON.stringify(want) !== JSON.stringify(got)) {
        wrong++;
        console.log(`WRONG ${what}: wanted ${JSON.stringify(want)}, got ${JSON.stringify(got)}`);
    }
};
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

/** Watches the question for a while, as a mounted menu entry does: no new mount, no focus. */
async function watch(uuid, answers, ms) {
    const client = new QueryClient();
    let calls = 0;
    const observer = new QueryObserver(
        client,
        hereQuery(uuid, async () => {
            const next = answers[Math.min(calls++, answers.length - 1)];
            if (typeof next === 'number') throw Object.assign(new Error('no'), { response: { status: next } });
            return { fits: next };
        })
    );
    const stop = observer.subscribe(() => {});
    await sleep(ms);
    const data = observer.getCurrentResult().data;
    stop();
    client.clear();
    return { calls, fits: data?.fits };
}

const [failedOnce, refused, gone, plain, none] = await Promise.all([
    watch('a', [500, true], 7000),
    watch('b', [403], 7000),
    watch('c', [404], 7000),
    watch('d', [false], 7000),
    watch(undefined, [true], 500),
]);
is('a failed answer is asked again while the entry is there', { calls: 2, fits: true }, failedOnce);
is('"not yours" is an answer', { calls: 1, fits: false }, refused);
is('"not there" is an answer', { calls: 1, fits: false }, gone);
is('another game is asked once', { calls: 1, fits: false }, plain);
is('nothing to ask', { calls: 0, fits: false }, none);
// A page of a hotel or an empty body instead of an answer: a failure with a word of its own, never data.
const tried = (data) => {
    try {
        return answered(data);
    } catch (error) {
        return error.response.status;
    }
};
is('what is no answer', [502, 502, 502, 502, { a: 1 }], ['<html>', '', null, [], { a: 1 }].map(tried));
// The order of an Arabic list may not hang on its first letter: a list within a list was turned round.
is('an Arabic list runs from the right', '\u2067\u2068on\u2069، \u2068\u2067\u2068v1\u2069، \u2068a/b\u2069\u2069\u2069\u2069', listed(['on', listed(['v1', 'a/b'], 'ar')], 'ar'));
is('other lists carry no signs', ['', 'a, b', 'a、b'], [listed([], 'ar'), listed(['a', 'b'], 'en'), listed(['a', 'b'], 'zh-Hans')]);
// An addon from a release was once brought up to date from the source, with whatever its makers were working on.
is('what an update takes', [{ asset: null }, 'ask', { asset: 'a.zip' }, 'choose', 'choose'], [updateOf({ source: '1' }), updateOf({}), updateOf({}, [{ name: 'a.zip' }]), updateOf({}, [{ name: 'a.zip' }, { name: 'b.zip' }]), updateOf({}, [])]);
console.log(`${asked} asked, ${wrong} wrong`);
process.exit(wrong ? 1 : 0);
