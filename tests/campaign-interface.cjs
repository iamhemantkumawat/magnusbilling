const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
function load(file, admin = false) {
    let view;
    const Ext = {
        Object: {each: (obj, fn) => Object.entries(obj).forEach(([k,v])=>fn(k,v))}, Array: {each: (items, fn) => items.forEach(fn)},
        decode: JSON.parse,
        define: (_, config) => { view = config; },
        create: () => ({}), String: {htmlEncode: String},
        Date: {format: date => date.toISOString()}
    };
    vm.runInNewContext(fs.readFileSync('classic/src/view/' + file + '.js','utf8'),
        { Ext, window: {}, App: {user: {isAdmin:admin,isClient:!admin,campaign_user_limit:10}}, t: x => x, localStorage: null });
    return view;
}
const list = load('campaignDashboard/List');
list.mon = list.on = () => {};
list.store = {on() {}};
list.callParent = () => {};
list.initComponent();
const row = {runId:1, runStatus:'running', callsTotalNumbers:20, callsRemaningToDial:15};
const render = (key,value) => list.columns.find(c => c.dataIndex === key)
    .renderer(value, {}, {get: name => row[name]});
assert.match(render('runProgress',25), /5 \/ 20 · 25%/);
assert.match(render('runEta',60), /^~ /);
assert.equal(render('runEta',null),'—');
row.runStatus = 'paused';
assert.equal(render('runEta',60),'—');
row.runId = 0;
assert.equal(render('runProgress',0),'—');
const form = load('campaign/Form');
let valid = false, focused = false;
const first = {tab:{},query:()=>[{isVisible:()=>true,isValid:()=>valid,focus:()=>{focused=true;}}]};
const last = {tab:{}};
let current = first;
const panel = {items:{items:[first,{tab:{hidden:true}},{tab:{disabled:true}},last]},
    getActiveTab:()=>current,setActiveTab:tab=>{current=tab;}};
form.moveStep(panel,1);
assert.ok(focused);
assert.equal(current,first);
valid=true;
form.moveStep(panel,1);
assert.equal(current,last);
form.moveStep(panel,1);
assert.equal(current,last);
form.moveStep(panel,-1);
assert.equal(current,first);
console.log('Campaign display and navigation checks passed');
for (const admin of [true,false]) {
    const wizard = load('campaign/Form',admin);
    wizard.callParent = () => {};
    wizard.initComponent();
    const cards = wizard.items[0].items;
    assert.equal(cards.at(-1).itemId,'voiceReview');
    assert.equal(cards[1].title,'Contacts');
    assert.ok(cards[2].items.some(item=>item.name==='voice_flow'));
    assert.equal(cards[2].items.some(item=>item.text==='Campaign speech settings (root)'),false);
    const cap = cards[5].items.find(item=>item.name==='voice_concurrency');
    assert.equal(cap.minValue,1);
    assert.equal(cap.value,1);
    assert.equal(cap.allowDecimals,false);
    const shown = {};
    const tabs = {down: key => ({tab:{setVisible(value){shown[key]=value;}}})};
    wizard.down = key => ({tab: tabs.down(key).tab, setVisible: value => {shown[key]=value;}});
    const flow = cards[2].items.find(item=>item.name==='voice_flow');
    for (const value of ['{"p1":"end"}','']) {
        flow.listeners.change(flow,value);
        assert.equal(shown['#campaignForward'],!value);
        assert.equal(shown['[name=voice_audio_key]'],!value);
    }
    wizard.syncWizard(tabs,true,'manual');
    assert.equal(shown['#campaignSchedule'],false);
    assert.equal(shown['#campaignMessages'],false);
    wizard.syncWizard(tabs,true,'scheduled');
    assert.equal(shown['#campaignSchedule'],true);
    wizard.syncWizard(tabs,false,'manual');
    assert.equal(shown['#campaignMessages'],true);
}
console.log('Client and admin wizard configurations passed');

const labels = load('main/MainController').campaignMenuLabel;
assert.equal(labels('Campaigns DashBoard'), 'Campaigns Dashboard');
assert.equal(labels('Campaign Report'), 'Campaign Call Report');
assert.equal(labels('Quick Campaign'), 'Create Quick Campaign');
assert.equal(labels('Campanhas'), 'Campanhas');
assert.ok(!fs.readFileSync('classic/src/Application.js','utf8').includes("'TrunkSipCodes'"));
assert.ok(load('trunkSipCodes/List').requires.includes('MBilling.store.TrunkSipCodes'));
