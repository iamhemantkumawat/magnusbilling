const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const App = {user:{isAdmin:true, menu:[{rows:[{module:'callsummarydayprefix',action:'r'}]}]}};
let config;
const Ext = {
    define: (_, c) => {config = c;},
    Element: {getViewportHeight:()=>900,getViewportWidth:()=>1440},
    Array: {some:(items,f)=>items.some(f),each:(items,f)=>items.forEach(f)},
    String: {htmlEncode: s => s.replaceAll('<','&lt;')},
    util: {Format:{number:String}}
};
function load(name) {
    vm.runInNewContext(fs.readFileSync('classic/src/view/dashboard/'+name+'.js','utf8'),
        {Ext,App,window:{}, t:s=>s});
    return config;
}
const ctrl = load('DashboardController');
const bars = ctrl.destinationBars;
const rows = [38,28,16,10].map((calls,i)=>({calls,total:100,destination:'<test>',prefix:i}));
assert.match(bars(rows), /Others.*8%/);
assert.doesNotMatch(bars(rows), /<test>/);
assert.match(bars([]), /No answered calls/);
assert.doesNotMatch(bars([{calls:3,total:3,prefix:'351'}]), /Others/);
const home=load('Module');
home.callParent=()=>{};
home.initComponent();
assert.equal(home.items.at(-2).userCls,'big-60 small-100');
assert.equal(home.items.at(-1).reference,'destinationPrefixes');
assert.equal(home.items.at(-1).userCls,'big-40 small-100');
for (const limit of [true,false]) {
    App.user.adminLimitUsers=limit;
    if (!limit) App.user.menu=[];
    home.initComponent();
    assert.equal(home.items.at(-1).userCls,'big-100 small-100');
}
console.log('Dashboard prefix checks passed');

const calls = [];
Ext.Ajax = {request: req => calls.push(req)};
Ext.Date = {format: d => d, parse: d => d};
Ext.isArray = Array.isArray;
Ext.decode = JSON.parse;
const picker = {setMaxValue(d){this.max=d;}, setValue(d){this.day=d;}};
const panel = {rendered:true, down:()=>picker, update(html){this.html=html;}};
ctrl.lookupReference=()=>panel;
ctrl.loadDestinations(panel);
assert.equal(calls[0].params.day,undefined);
ctrl.selectPrefixDay({isXType:()=>true,getValue:()=> '2026-12-17'});
assert.equal(calls[1].params.day,'2026-12-17');
function reply(index,day,rows) {
    calls[index].callback(null,true,{responseText:JSON.stringify({day,today:'2026-12-20',rows,success:true})});
}
reply(1,'2026-12-17',rows);
reply(0,'2026-12-20',[]);
assert.equal(picker.day,'2026-12-17');
assert.match(panel.html,/Others/);
ctrl.selectPrefixDay({isXType:()=>false});
assert.equal(calls[2].params.day,undefined);
reply(2,'2026-12-20',[]);
assert.equal(picker.day,picker.max);
assert.match(panel.html,/Answered calls · Today/);
assert.match(panel.html,/No answered calls/);
assert.doesNotMatch(fs.readFileSync('classic/src/Application.js','utf8'),/magnusbilling\.org\/iframe\.php/);
console.log('Daily selection, stale response, today and news removal checks passed');

picker.setVisible = visible => {picker.visible=visible;};
ctrl.selectPrefixDay({isXType:()=>true,getValue:()=> '2026-12-17'});
ctrl.selectPrefixPeriod({getItemId:()=> 'prefixWeek'});
assert.equal(calls[4].params.period,'week');
assert.equal(calls[4].params.day,undefined);
assert.equal(picker.visible,false);
reply(4,'2026-12-20',rows);
reply(3,'2026-12-17',[]);
assert.match(panel.html,/Last 7 days/);
ctrl.selectPrefixPeriod({getItemId:()=> 'daily'});
assert.equal(calls[5].params.day,'2026-12-17');
assert.equal(picker.visible,true);
reply(5,'2026-12-17',rows);
assert.doesNotMatch(panel.html,/Last 7 days/);
console.log('Weekly toggle and daily date restoration passed');
