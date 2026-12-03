import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { spawnSync } from 'node:child_process'
import * as styles from '../../../../utils/report-designer-styles.js'

const root = resolve(import.meta.dirname, '../../../../../..')
const source = readFileSync(resolve(import.meta.dirname, 'TemplateEditorModal.vue'), 'utf8')
const slice = (start, end) => {
  const from = source.indexOf(start)
  const to = source.indexOf(end, from)
  assert.ok(from >= 0 && to > from, `Missing compiler boundary: ${start}`)
  return source.slice(from, to)
}

// Execute the real compiler/normalizer without mounting the API-backed editor.
const runtime = new Function('styles', `
  const { contentForTextStyle, mergeConfiguredStyles, normalizeElementTextStyle,
    scopedBlockTextStyleCss, styleObjectToCss } = styles;
  let generatedIdSequence = 0;
  ${slice('const createDesignerId =', '\nconst pageDimensions =')}
  ${slice('const getBlockScopeClass =', '\nconst collectBlocks =')}
  ${slice('const defaultBlockStyle =', '\nconst fontSizeOptions =')}
  ${slice('const isStaticCellCovered =', '\nconst selectedStaticCoordinates =')}
  ${slice('const normalizeStaticTextStyle =', '\n// Variables dictionary')}
  ${slice('const tableGroups =', '\nconst customCellTypeLabel =')}
  ${slice('const normalizeCssDimension =', '\nconst getBlockStyle =')}
  ${slice('const customTableCellTextStyle =', '\nconst tablePreviewContentStyle =')}
  return { normalizeBlock, compileBlockToHtml };
`)(styles)

test('boolean visibility objects survive normalize, compile, serialize and reopen', () => {
  for (const [equals, mode] of [[false, 'falsy'], [0, 'falsy'], [true, 'truthy'], [1, 'truthy']]) {
    const block = { id: 'conditional', type: 'text', content: 'VISIBLE',
      visibleWhen: { parameter: 'p_show_room_info', equals } }
    const normalized = runtime.normalizeBlock(block)
    assert.equal(normalized.visibleWhen, 'parameters.p_show_room_info')
    assert.equal(normalized.visibleWhenMode, mode)
    const reopened = runtime.normalizeBlock(JSON.parse(JSON.stringify(normalized)))
    assert.deepEqual(reopened, normalized)
    for (const input of [block, reopened]) {
      const html = runtime.compileBlockToHtml(input)
      assert.match(html, /data-visible-by="parameters\.p_show_room_info"/)
      assert.ok(html.includes(`data-visible-when="${mode}"`))
      assert.doesNotMatch(html, /\[object Object\]/)
    }
    assert.equal(typeof block.visibleWhen, 'object', 'compile must not mutate its input')
  }
})

test('string conditions retain their path and mode; prefixed object paths are not doubled', () => {
  for (const path of ['parameters.p_details', 'report.show_details']) {
    for (const mode of ['truthy', 'falsy']) {
      const block = runtime.normalizeBlock({ type: 'text', visibleWhen: path, visibleWhenMode: mode })
      assert.equal(block.visibleWhen, path)
      assert.equal(block.visibleWhenMode, mode)
    }
  }
  assert.equal(runtime.normalizeBlock({ visibleWhen: { parameter: 'parameters.p_details', equals: true } }).visibleWhen,
    'parameters.p_details')
  assert.throws(() => runtime.normalizeBlock({ visibleWhen: { parameter: 'p_details', equals: 'ALL' } }), /chưa được hỗ trợ/)
})

test('default font does not override child typography; explicit override still compiles', () => {
  const block = runtime.normalizeBlock({ id: 'font', type: 'text', content: '<h2 style="font-size:20px">Title</h2>' })
  assert.equal(block.style.fontSize, '13px')
  const html = runtime.compileBlockToHtml(block)
  assert.match(html, /font-size:20px/)
  assert.doesNotMatch(html, /font-size:\s*13px\s*!important/)
  block.style.fontSize = '18px'
  block.textStyleOverrides = { fontSize: true }
  assert.match(runtime.compileBlockToHtml(block), /font-size:\s*18px\s*!important/)

  // Evaluate the canvas CSS with the same blocks to check preview/runtime agree.
  const canvas = new Function('blocks', 'computed', 'scopedBlockTextStyleCss', `
    ${slice('const getBlockScopeClass =', '\nconst blockTypeLabel =')}
    ${slice('const scopedBlockFontCss =', '\nconst standardHeaderBandCss =')}
    return scopedBlockFontCss;
  `)
  block.textStyleOverrides = {}
  assert.equal(canvas({ value: { header: [], detail: [block], footer: [] } }, fn => fn(), styles.scopedBlockTextStyleCss), '')
  block.textStyleOverrides.fontSize = true
  assert.match(canvas({ value: { header: [], detail: [block], footer: [] } }, fn => fn(), styles.scopedBlockTextStyleCss), /18px !important/)
})

test('compiled conditional tables select the correct branch in the real PHP renderer', () => {
  const table = (id, equals) => ({ id, type: 'table', dataSource: 'rows',
    visibleWhen: { parameter: 'p_show_room_info', equals },
    columns: [{ id: `${id}_value`, label: id, value: 'row.Amount', cellStyle: { fontSize: '16px' } }] })
  const blocks = [table('SUMMARY', false), table('DETAIL', true)].map(runtime.normalizeBlock)
  const html = blocks.map(runtime.compileBlockToHtml).join('')
  assert.match(html, /font-size:\s*16px/)
  const php = `require $argv[1].'/backend/vendor/autoload.php';
    $container=new \\Illuminate\\Container\\Container();
    \\Illuminate\\Container\\Container::setInstance($container);
    \\Illuminate\\Support\\Facades\\Facade::setFacadeApplication($container);
    $container->instance('log',new \\Psr\\Log\\NullLogger());
    $payload=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    echo (new \\App\\Services\\TemplateRendererService())->render($payload['html'],null,$payload['data']);`
  for (const value of [false, true, 0, 1, '0', '1']) {
    const result = spawnSync('php', ['-r', php, root], { encoding: 'utf8',
      input: JSON.stringify({ html, data: { parameters: { p_show_room_info: value }, rows: [{ Amount: 12345 }] } }) })
    assert.equal(result.status, 0, result.stderr)
    const detail = [true, 1, '1'].includes(value)
    assert.ok(result.stdout.includes(`<th`) && result.stdout.includes('12345'))
    assert.ok(result.stdout.includes(detail ? 'DETAIL' : 'SUMMARY'))
    assert.ok(!result.stdout.includes(detail ? 'SUMMARY' : 'DETAIL'))
    assert.doesNotMatch(result.stdout, /\[object Object\]/)
  }
})
