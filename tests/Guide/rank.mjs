// Runs the script of a generated incident guide without a browser and prints the ranked category
// titles and the parts of the best match for a query: `node tests/Guide/rank.mjs <incident.html> "<query>" ["<next query>"]`.
// With a next query, the address changes to it after the first ranking, as a new link to an open tab does.
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const [, , file, query, nextQuery] = process.argv;
const html = readFileSync(file, 'utf8');
const data = html.match(/<script id="guide-data" type="application\/json">([\s\S]*?)<\/script>/)[1];
const script = html.match(/<script>\n([\s\S]*?)<\/script>/)[1];

const elements = {};
const element = (id) => (elements[id] ??= { id, textContent: id === 'guide-data' ? data : '', innerHTML: '', value: '', hidden: false, open: false, addEventListener() {}, focus() {} });

const windowListeners = {};
const location = { hash: `#q=${encodeURIComponent(query)}`, pathname: '/incident.html' };

vm.runInNewContext(script, {
  document: { getElementById: element, addEventListener() {}, activeElement: null },
  window: { addEventListener: (type, listener) => { (windowListeners[type] ??= []).push(listener); } },
  location,
  history: { replaceState() {} },
  URLSearchParams,
  setTimeout,
  clearTimeout,
  console,
});

if (nextQuery !== undefined) {
  location.hash = `#q=${encodeURIComponent(nextQuery)}`;
  (windowListeners.hashchange ?? []).forEach((listener) => listener());
}

const titles = [...elements.results.innerHTML.matchAll(/<h2>([^<]*)<\/h2>/g)].map((m) => m[1]);
const first = elements.results.innerHTML.split('<h2>')[1] ?? '';
const parts = [...first.matchAll(/<span [^>]*class="part-id">([^<]*)<\/span>/g)].map((m) => m[1]);
console.log(JSON.stringify({ titles, parts }));
