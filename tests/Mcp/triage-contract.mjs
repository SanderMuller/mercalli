// Asserts that the LikeC4 MCP server answers the incident triage contract on a model.
// Usage: node tests/Mcp/triage-contract.mjs <workspace>
import { spawn } from 'node:child_process';
import assert from 'node:assert/strict';

const proc = spawn('npx', ['likec4', 'mcp', '--stdio', '--no-watch', process.argv[2] ?? '.'], { stdio: ['pipe', 'pipe', 'ignore'] });
let buffer = '';
const pending = new Map();
proc.stdout.on('data', (chunk) => {
  buffer += chunk;
  let nl;
  while ((nl = buffer.indexOf('\n')) >= 0) {
    const line = buffer.slice(0, nl).trim();
    buffer = buffer.slice(nl + 1);
    if (!line) {
      continue;
    }
    const msg = JSON.parse(line);
    if (msg.id && pending.has(msg.id)) {
      pending.get(msg.id)(msg);
      pending.delete(msg.id);
    }
  }
});
let nextId = 1;
const send = (method, params) => new Promise((resolve) => {
  const id = nextId++;
  pending.set(id, resolve);
  proc.stdin.write(JSON.stringify({ jsonrpc: '2.0', id, method, params }) + '\n');
});
const call = async (name, args) => {
  const res = await send('tools/call', { name, arguments: args });
  assert.ok(!res.error && !res.result.isError, `${name} failed: ${JSON.stringify(res.error ?? res.result)}`);
  return res.result.structuredContent ?? JSON.parse(res.result.content[0].text);
};

await send('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'mercalli-probe', version: '0' } });
proc.stdin.write(JSON.stringify({ jsonrpc: '2.0', method: 'notifications/initialized' }) + '\n');

try {
  // Step 1 + 4: symptom text → categories (two categories share "lock wait timeout")
  const search = await call('search-element', { search: 'kind:incidentCategory lock wait timeout' });
  assert.deepEqual(search.found.map((f) => f.id).sort(), ['gen.incidents.database', 'gen.incidents.migration']);
  const hookSearch = await call('search-element', { search: 'kind:incidentCategory deploy hook' });
  assert.deepEqual(hookSearch.found.map((f) => f.id).sort(), ['gen.incidents.deploy', 'gen.incidents.migration']);
  // A raw error string fails: every word must match. The triage skill must search key words.
  const rawError = await call('search-element', { search: 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded' });
  assert.equal(rawError.total, 0);

  // Step 2: category → checks, where to look, related flows, highlight views
  const migration = await call('read-element', { id: 'gen.incidents.migration' });
  for (const key of ['incidentTag', 'checks', 'whereToLook', 'relatedFlows', 'highlightViews']) {
    assert.ok(migration.metadata[key], `metadata ${key} missing`);
  }
  assert.ok(migration.metadata.relatedFlows.includes('gen_flow_vapor_deployment'), 'deploy flow missing from relatedFlows');

  // Step 3: tag → affected elements and views
  const tagged = await call('query-by-tags', { anyOf: ['incident-migration'] });
  assert.deepEqual(tagged.results.map((r) => r.id).sort(), ['gen.cloud.database', 'gen.cloud.deployer', 'gen.operator', 'gen.vapor.cli_lambda', 'gen.vapor.database']);
  const views = new Set(tagged.results.flatMap((r) => r.includedInViews.map((v) => v.id)));
  for (const view of ['gen_incident_migration_vapor', 'gen_incident_migration_cloud', 'gen_flow_vapor_deployment']) {
    assert.ok(views.has(view), `view ${view} missing`);
  }
  console.log('triage contract: 4/4 steps pass');
} finally {
  proc.kill();
}
process.exit(0);
