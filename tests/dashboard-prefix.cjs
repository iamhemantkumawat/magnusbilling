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
