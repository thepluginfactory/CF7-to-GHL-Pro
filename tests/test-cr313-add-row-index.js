/**
 * Standalone test (node + php, no browser):
 *   node tests/test-cr313-add-row-index.js [path to class-pro-form-settings.php]
 *
 * CR313: "Add Mapping Row" numbered the new row with the current row count. With saved rows
 * 0,1,2, removing row 0 and adding a row gave the new row index 2, the same as the existing
 * row 2; both posted as cf7_to_ghl_pro_mapping[2][...] and PHP kept only one, so a saved mapping
 * was silently lost on save.
 *
 * Renders the REAL panel and footer script (tests/render-panel-json.php), then runs that script
 * in a vm with a small jQuery stand-in over the rendered rows (same pattern as FB-Call-Now's
 * tests/js harness). Exit code 0 = pass, 1 = fail.
 */
const { execFileSync } = require('child_process');
const path = require('path');
const vm = require('vm');

const args = [path.join(__dirname, 'render-panel-json.php')].concat(process.argv.slice(2));
const { rows: initialRows, script } = JSON.parse(execFileSync('php', args, { encoding: 'utf8' }));

let rows = initialRows.slice();
const handlers = {};
const DOC = { doc: true };
const NAME_RE = /name="([^"]+)"/g;

function names(html) {
  return [...html.matchAll(NAME_RE)].map((m) => m[1]);
}
function el(name) {
  return { name, getAttribute: (a) => (a === 'name' ? name : null) };
}
function wrap(list) {
  return {
    length: list.length,
    each(fn) { list.forEach((e, i) => fn.call(e, i, e)); return this; },
    attr(a) { return list[0] && list[0].getAttribute(a); },
  };
}
function $(sel) {
  if (sel === DOC) {
    return {
      ready(fn) { fn($); },
      on(evt, target, fn) { handlers[evt + ' ' + target] = fn; return this; },
    };
  }
  if (sel && sel.getAttribute) return wrap([sel]);
  if (sel === '.cf7-ghl-pro-mapping-table tbody tr') return wrap(rows.map(() => ({ getAttribute: () => null })));
  if (sel === '.cf7-ghl-pro-mapping-table tbody') return { append(html) { rows.push(html); } };
  const m = /^\.cf7-ghl-pro-mapping-table tbody \[name\^="([^"]+)"\]$/.exec(sel);
  if (m) return wrap(rows.flatMap(names).filter((n) => n.startsWith(m[1])).map(el));
  throw new Error('jQuery stand-in: unsupported selector ' + JSON.stringify(sel));
}
const sandbox = { jQuery: $, document: DOC, ajaxurl: '/wp-admin/admin-ajax.php' };
vm.runInNewContext(script, sandbox);

const addRow = () => handlers['click #cf7-ghl-pro-add-row']({ preventDefault() {} });
const rowIndex = (html) => {
  const idx = [...new Set(names(html).map((n) => (/^cf7_to_ghl_pro_mapping\[(\d+)\]/.exec(n) || [])[1]))];
  return idx.length === 1 ? idx[0] : 'mixed:' + idx.join(',');
};

let fails = 0;
function check(name, ok) {
  console.log((ok ? 'PASS ' : 'FAIL ') + name);
  fails += ok ? 0 : 1;
}

check('panel renders the three saved rows as 0,1,2', JSON.stringify(rows.map(rowIndex)) === '["0","1","2"]');

// remove saved row 0, then add a row
rows.splice(0, 1);
addRow();
let idx = rows.map(rowIndex);
check('after removing a row, the new row gets an unused index', new Set(idx).size === idx.length);
check('the new row is numbered after the highest saved row', idx[idx.length - 1] === '3');

// two more rows in a row stay unique too
addRow();
addRow();
idx = rows.map(rowIndex);
check('several added rows never share an index', new Set(idx).size === idx.length);

// an empty table starts at 0
rows = [];
addRow();
check('an empty table starts at index 0', rowIndex(rows[0]) === '0');

console.log('FAILURES: ' + fails);
process.exit(fails ? 1 : 0);
