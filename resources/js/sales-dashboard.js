import { salesReportCharts as charts } from './sales-report-charts.js';
export function trendGroups(rows, limit = 12) {
    if (rows.length <= limit) return rows;
    const size = Math.ceil(rows.length / limit), result = [];
    for (let i=0; i<rows.length; i+=size) {
        const group=rows.slice(i,i+size);
        result.push({ ...group[0], id:group[0].id+'|'+group.at(-1).id, label:group[0].label+' — '+group.at(-1).label,
            value:group.reduce((sum,row)=>sum+BigInt(row.value),0n).toString() });
    }
    return result;
}
const exact = value => { try { return BigInt(value).toLocaleString('fa-IR'); } catch { return new Intl.NumberFormat('fa-IR').format(value); } };
export function salesDashboardCharts(data) {
    return {
        bars() { return charts.bar(data.mode==='trend'?trendGroups(data.rows):data.rows,{horizontal:data.horizontal,metricLabel:data.unit,formatValue:exact,action:data.mode==='trend'?'bucket':'seller'}); },
        donut() { return charts.donut(data.methods,{totalLabel:'دریافت اولیه در بازه',formatValue:exact,exactTotal:data.methods.reduce((a,r)=>a+BigInt(r.value),0n).toString()}); },
        treemap() { return charts.treemap(data.nodes,{metricLabel:data.unit,formatValue:exact,action:'drill',width:innerWidth<=600?480:1000,height:innerWidth<=600?400:320}); },
        chartClick(event, wire) {
            const el=event.target.closest('[data-action]'); if(!el)return;
            const {action,id}=el.dataset;
            if(action==='drill')wire.drill(data.level,id);
            else if(action==='payment-method')wire.openDetails('method',id);
            else if(action==='bucket')wire.openDetails('bucket',id);
            else if(action==='seller')wire.openDetails('seller',id);
        },
    };
}
export function salesReportUi() {
    return { more:false, opener:null, listScroll:0,
        open(dialog){if(dialog.open)return;this.opener=document.activeElement;dialog.showModal();},
        restore(){if(this.opener?.isConnected)this.opener.focus();},
        moveTab(event,direction){const tabs=[...event.currentTarget.querySelectorAll('[role=tab]')];const index=tabs.indexOf(document.activeElement);const next=tabs[(index+direction+tabs.length)%tabs.length];next?.focus();next?.click();},
    };
}
