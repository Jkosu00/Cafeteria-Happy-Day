import { Chart, BarController, BarElement, LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Legend);

const reduced=matchMedia('(prefers-reduced-motion: reduce)');
const charts=new Map();
const colors=['#25866b','#b45f63','#ad674b','#547b93'];
const money=new Intl.NumberFormat('es-SV',{minimumFractionDigits:0,maximumFractionDigits:2});

function palette(){
    return document.documentElement.dataset.theme==='dark'
        ? {text:'#d8e9de',grid:'#345044'} : {text:'#435c50',grid:'#dce5db'};
}

function show(frame){
    if (charts.has(frame)) return;
    const spec=JSON.parse(frame.dataset.hdChart);
    const line=spec.type==='line';
    const {text,grid}=palette();
    const chart=new Chart(frame.querySelector('canvas'),{
        type:line?'line':'bar',
        data:{labels:spec.labels,datasets:spec.series.map((series,index)=>({
            label:series.label,data:series.values,
            backgroundColor:colors[index % colors.length],
            borderColor:colors[index % colors.length],
            borderWidth:line?2.5:0,borderRadius:5,maxBarThickness:42,tension:.28,
            pointRadius:line&&spec.labels.length<=14?3:0,pointHoverRadius:5,
        }))},
        options:{
            locale:'es-SV',responsive:true,maintainAspectRatio:false,
            animation:reduced.matches?false:{duration:320},
            interaction:{mode:'index',intersect:false},
            scales:{
                x:{ticks:{color:text,maxTicksLimit:8},grid:{display:false},border:{display:false}},
                y:{beginAtZero:!line,ticks:{color:text,maxTicksLimit:5,callback:value=>money.format(value)},grid:{color:grid},border:{display:false}},
            },
            plugins:{
                legend:{display:spec.series.length>1,position:'bottom',labels:{color:text,usePointStyle:true,font:{size:11},padding:14}},
                tooltip:{callbacks:{label:context=>context.dataset.label+' · '+money.format(context.parsed.y)+' '+spec.units}},
            },
        },
    });
    charts.set(frame,chart);
}

const frames=document.querySelectorAll('[data-hd-chart]');
if ('IntersectionObserver' in window) {
    const observer=new IntersectionObserver(entries=>{
        for(const item of entries) if(item.isIntersecting){ show(item.target);observer.unobserve(item.target); }
    },{rootMargin:'180px'});
    for(const frame of frames) observer.observe(frame);
} else for(const frame of frames) show(frame);

new MutationObserver(()=>{
    const {text,grid}=palette();
    for(const chart of charts.values()){
        chart.options.scales.x.ticks.color=text;
        chart.options.scales.y.ticks.color=text;
        chart.options.scales.y.grid.color=grid;
        chart.options.plugins.legend.labels.color=text;
        chart.update('none');
    }
}).observe(document.documentElement,{attributeFilter:['data-theme']});

