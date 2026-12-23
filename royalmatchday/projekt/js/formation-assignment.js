/* Global maximum matching for at most eleven starters. No strength/engine rules live here. */
(function(root){
 'use strict';
 function solve(players,slots,equivalent,automatic,preserveSaved){
   var memo={};
   function score(p,s){
     if(p.blocked)return -1;
     var exact=p.old===s.code;
     var stored=String(p.old||'').split('.')[0]===String(s.code||'').split('.')[0];
     if(!automatic)return (preserveSaved?stored:exact)?100000000+(exact?1:0): -1;
     var hp=equivalent(p.main,s.code),np=equivalent(p.second,s.code)||equivalent(p.third,s.code);
     // Registered positions only. A goalkeeper is never assigned to an outfield slot.
     // Loading an existing save also preserves deliberately assigned foreign roles.
     // Missing roles fall back to registered HP/NP, and coverage always comes first.
     if(!hp&&!np&&!(preserveSaved&&stored))return -1;
     if(preserveSaved)return 100000000+(stored?1000000:0)+(hp?10000:np?100:0)+(exact?10:0);
     return 100000000+(hp?1000000:0)+(np&&!hp?10000:0)+(exact?100:equivalent(p.old,s.code)?10:0);
   }
   function dp(i,mask){
     if(i===slots.length)return {value:0,count:1,choice:-1};
     var key=i+':'+mask;if(memo[key])return memo[key];
     var tail=dp(i+1,mask),best={value:tail.value,count:tail.count,choice:-1};
     players.forEach(function(p,j){if(mask&(1<<j))return;var w=score(p,slots[i]);if(w<0)return;var t=dp(i+1,mask|(1<<j)),v=w+t.value;if(v>best.value)best={value:v,count:t.count,choice:j};else if(v===best.value)best.count=Math.min(2,best.count+t.count);});
     memo[key]=best;return best;
   }
   var best=dp(0,0),ids=[],mask=0;
   slots.forEach(function(s,i){var j=dp(i,mask).choice;ids.push(j<0?0:players[j].id);if(j>=0)mask|=1<<j;});
   return {ids:ids,ambiguous:best.count>1,unassigned:players.filter(function(p){return ids.indexOf(p.id)<0;}).map(function(p){return p.id;})};
 }
 var api={solve:solve};root.FTGAssignment=api;if(typeof module!=='undefined')module.exports=api;
})(typeof window!=='undefined'?window:globalThis);
