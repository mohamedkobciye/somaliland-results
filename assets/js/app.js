(function(){
  document.addEventListener('click',function(e){
    var el=e.target.closest('[data-confirm]');
    if(el && !window.confirm(el.getAttribute('data-confirm'))){e.preventDefault();e.stopPropagation();}
    var p=e.target.closest('[data-print]');
    if(p){e.preventDefault();window.print();}
    var t=e.target.closest('.sidebar-toggle');
    if(t){document.querySelector('.sidebar').classList.toggle('open');}
  });
  document.addEventListener('submit',function(e){
    var f=e.target;
    var msg=f.getAttribute('data-confirm');
    if(msg && !window.confirm(msg)){e.preventDefault();}
  });
  if(/[?&]autoprint=1/.test(location.search)){window.addEventListener('load',function(){setTimeout(function(){window.print();},350);});}

  // Cascading region -> district -> school selects
  function cascade(root){
    var reg=root.querySelector('[data-geo="region"]'),dis=root.querySelector('[data-geo="district"]'),sch=root.querySelector('[data-geo="school"]');
    function filter(sel,attr,val){
      if(!sel)return;var keep=false;
      Array.prototype.forEach.call(sel.options,function(o){
        if(!o.value){o.hidden=false;return;}
        var show=!val||o.getAttribute(attr)===val;o.hidden=!show;o.disabled=!show;
        if(o.selected&&!show){keep=true;}
      });
      if(keep){sel.value='';}
    }
    function onReg(){if(dis){filter(dis,'data-region',reg?reg.value:'');}onDis();}
    function onDis(){if(sch){var v=dis?dis.value:'';
      if(v){filter(sch,'data-district',v);}else if(reg&&reg.value){
        Array.prototype.forEach.call(sch.options,function(o){if(!o.value)return;var ok=o.getAttribute('data-region')===reg.value;o.hidden=!ok;o.disabled=!ok;if(o.selected&&!ok)sch.value='';});
      }else{filter(sch,'data-district','');}}}
    if(reg)reg.addEventListener('change',onReg);if(dis)dis.addEventListener('change',onDis);
    onReg();
  }
  document.querySelectorAll('[data-geo-root]').forEach(cascade);

  // Marks grid: Enter moves down, mark edited cells
  var grid=document.querySelector('.marks-grid');
  if(grid){
    grid.addEventListener('input',function(e){if(e.target.matches('input[type=text]')){e.target.classList.toggle('dirty',e.target.value!==e.target.defaultValue);}});
    grid.addEventListener('keydown',function(e){
      if(e.key==='Enter'&&e.target.matches('input[type=text]')){
        e.preventDefault();
        var col=e.target.getAttribute('data-col'),row=parseInt(e.target.getAttribute('data-row'),10)+(e.shiftKey?-1:1);
        var nx=grid.querySelector('input[data-col="'+col+'"][data-row="'+row+'"]');if(nx){nx.focus();nx.select();}
      }
    });
    window.addEventListener('beforeunload',function(e){if(grid.querySelector('input.dirty')&&!grid.closest('form').dataset.saving){e.preventDefault();e.returnValue='';}});
    grid.closest('form').addEventListener('submit',function(){this.dataset.saving='1';});
  }
})();
