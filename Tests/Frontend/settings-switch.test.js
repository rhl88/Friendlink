/**
 * 友情链接 · 应用设置页 switch 取值回归测试
 *
 * 运行：node app/Apps/Friendlink/Tests/Frontend/settings-switch.test.js
 * （在 code 目录下执行，无需任何 npm 依赖）
 *
 * 原理：直接读取 Views/settings/index.blade.php 的真实内联 script，
 * 在忠实的 layui / jQuery mock 环境中执行，复现「回填 → 点开启 → 保存」全过程。
 *
 * mock 关键点：layui 的 form.val() 源码逻辑为
 *   /^(checkbox|radio)$/.test(t.type) && !t.checked || (out[name] = this.value)
 * 即：checkbox 未选中则跳过；选中则取元素的 this.value（而非固定 'on'）。
 * 因此一旦回填阶段用 .val('0') 把 checkbox 的 value 从 'on' 污染成 '0'，
 * 勾选后 form.val() 仍取到 '0'，保存时若判断 === 'on' 就会误存为关闭。
 */
'use strict';

const fs = require('fs');
const path = require('path');

const VIEW = path.join(__dirname, '..', '..', 'Views', 'settings', 'index.blade.php');
const html = fs.readFileSync(VIEW, 'utf8');

const scripts = [...html.matchAll(/<script(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/g)];
if (scripts.length === 0) {
  console.error('未找到内联 script');
  process.exit(1);
}
let code = scripts[scripts.length - 1][1].replace('{{ csrf_token() }}', 'test-token');

// 模拟表单元素：switch 的初始 value 为 layui 默认的 'on'（HTML 未写 value 属性）
function freshFields() {
  return {
    enable_apply: { type: 'checkbox', value: 'on', checked: false },
    apply_need_review: { type: 'checkbox', value: 'on', checked: false },
    apply_detect_link: { type: 'checkbox', value: 'on', checked: false },
    apply_notify_enable: { type: 'checkbox', value: 'on', checked: false },
    mail_audit_approved: { type: 'checkbox', value: 'on', checked: false },
    mail_audit_rejected: { type: 'checkbox', value: 'on', checked: false },
    default_status: { type: 'select', value: '1' },
    site_name: { type: 'text', value: '' },
  };
}

function runScenario(dbSettings, mutate, label) {
  const fields = freshFields();
  const handlers = {};
  let submitted = null;

  function wrap(key, field) {
    return {
      val(v) {
        if (arguments.length) { if (field) field.value = v === null ? '' : String(v); return this; }
        return field ? field.value : undefined;
      },
      prop(p, v) {
        if (arguments.length > 1) { if (field) field[p] = v; return this; }
        return field ? field[p] : undefined;
      },
      attr() { return this; },
      html() { return this; },
      show() { return this; },
      on(evt, fn) { handlers[key + ':' + evt] = fn; return this; },
    };
  }

  const $ = function (selector) {
    const m = /^\[name="([^"]+)"\]$/.exec(selector);
    if (m) return wrap('name:' + m[1], fields[m[1]] || null);
    return wrap(selector, null);
  };
  $.ajaxSetup = function () {};
  $.each = function (obj, cb) {
    if (Array.isArray(obj)) obj.forEach((v, i) => cb(i, v));
    else Object.keys(obj).forEach((k) => cb(k, obj[k]));
  };
  $.get = function (url, cb) {
    cb({ code: 0, data: Object.assign({}, dbSettings) });
    return { fail() { return this; } };
  };
  $.ajax = function (opts) {
    submitted = opts.data;
    if (opts.success) opts.success({ code: 0, message: 'ok' });
  };

  const form = {
    on() {},
    render() {},
    // 忠实复现 layui getValue：未选中的 checkbox 跳过；选中的取 this.value
    val() {
      const out = {};
      Object.keys(fields).forEach((name) => {
        const f = fields[name];
        if (f.type === 'checkbox' && !f.checked) return;
        out[name] = f.value;
      });
      return out;
    },
  };
  const layer = { msg() {}, load() { return 1; }, close() {} };
  const layui = {
    use(deps, cb) { cb(); },
    form, layer, jquery: $,
  };

  new Function('layui', code)(layui);

  // 触发用户交互（如点击 switch）
  if (mutate) mutate(fields);

  // 触发保存
  const save = handlers['#saveBtn:click'];
  if (!save) throw new Error(label + '：未捕获到 saveBtn 的 click 处理器');
  save();

  return submitted;
}

const results = [];
function expect(actual, expected, label) {
  const ok = actual === expected;
  results.push({ ok, label, actual, expected });
}

const baseDb = {
  enable_apply: '0', apply_need_review: '0', apply_detect_link: '0',
  apply_notify_enable: '0', apply_notify_email: '',
  default_status: '1', site_name: '',
  mail_audit_approved: '0', mail_audit_rejected: '0',
  smtpmail_available: '1', template_codes: 'x',
};

// 场景一：数据库关闭，用户点开启「开启前台申请」，保存应提交 '1'
const s1 = runScenario(baseDb, (f) => { f.enable_apply.checked = true; }, '场景一');
expect(s1 && s1.enable_apply, '1', '点开启后保存应提交 enable_apply=1');
expect(s1 && s1.apply_need_review, '0', '未改动的开关应保持 apply_need_review=0');

// 场景二：数据库开启，页面回填后直接保存，应保持 '1'
const dbOn = Object.assign({}, baseDb, { enable_apply: '1' });
const s2 = runScenario(dbOn, null, '场景二');
expect(s2 && s2.enable_apply, '1', '回填已开启的开关直接保存应保持 enable_apply=1');

// 场景三：邮件开关点开启，保存应提交 '1'
const s3 = runScenario(baseDb, (f) => { f.mail_audit_rejected.checked = true; }, '场景三');
expect(s3 && s3.mail_audit_rejected, '1', '点开启后保存应提交 mail_audit_rejected=1');

// 场景四：申请通知开关点开启，保存应提交 '1'
const s4 = runScenario(baseDb, (f) => { f.apply_notify_enable.checked = true; }, '场景四');
expect(s4 && s4.apply_notify_enable, '1', '点开启后保存应提交 apply_notify_enable=1');

let failed = 0;
results.forEach((r) => {
  if (r.ok) {
    console.log('  PASS  ' + r.label);
  } else {
    failed++;
    console.log('  FAIL  ' + r.label + '  (实际 ' + JSON.stringify(r.actual)
      + '，期望 ' + JSON.stringify(r.expected) + ')');
  }
});
console.log('\n' + (results.length - failed) + '/' + results.length + ' 通过');
process.exit(failed === 0 ? 0 : 1);
