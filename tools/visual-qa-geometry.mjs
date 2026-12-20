// Fixed geometry contracts for native CodeCart components, in CSS pixels.
// The same measurements run against the reference and the candidate; only
// the candidate must meet the new contract. Palette checks use computed CSS,
// not arbitrary pixel matching or a claim that color preferences are objective.
export function expectedGeometryChecks(name, viewport) {
  if (['admin-dashboard','admin-dark-dashboard','admin-language-en','admin-language-uk'].includes(name)) return ['search-reduced-motion','palette-dashboard'];
  if (['admin-products','admin-dark-products'].includes(name)) return viewport < 768 ? ['product-actions','palette-row-actions'] : ['palette-row-actions'];
  if (['admin-categories','admin-blog','admin-scheduler'].includes(name)) return ['palette-row-actions'];
  if (name === 'admin-product-image-manager') return ['manager-header'];
  if (name === 'admin-image-manager-settings') return ['manager-header','manager-watermark','manager-footer','manager-fields'];
  if (name === 'store-search' && viewport < 768) return ['search-controls','search-checkboxes','search-action'];
  if (/^installer-requirements(?:-bottom|-uk|-ru)?$/.test(name) && viewport < 768) return ['installer-tables','installer-heading-words'];
  return [];
}

// Serializable by Playwright, with no external browser-side dependencies.
export function measureGeometry(ids) {
  const checks = [];
  const visible = el => el && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
  const all = selector => [...document.querySelectorAll(selector)].filter(visible);
  const one = selector => all(selector)[0];
  const r = el => el?.getBoundingClientRect();
  const near = (a,b,tolerance=1.5) => Math.abs(a-b) <= tolerance;
  const round = n => Math.round(n*10)/10;
  const pair = (a,b) => a && b && near(a.width,b.width) && near(a.height,b.height) && near(a.top,b.top);
  const gap = (a,b) => b.left-a.right;
  const describe = a => a && [round(a.width),round(a.height),round(a.x),round(a.y)];
  const add = (id,pass,detail) => checks.push({id,pass:!!pass,detail});
  const rgb = value => String(value).match(/[\d.]+/g)?.slice(0,3).map(Number);
  const luminance = value => rgb(value)?.map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4).reduce((sum,n,i)=>sum+n*[.2126,.7152,.0722][i],0);
  const contrast = (a,b) => {
    const x=luminance(a), y=luminance(b);
    return Number.isFinite(x)&&Number.isFinite(y)?(Math.max(x,y)+.05)/(Math.min(x,y)+.05):0;
  };
  const chroma = value => { const c=rgb(value); return c?(Math.max(...c)-Math.min(...c))/255:1; };
  for (const id of ids) {
    if (id === 'palette-dashboard') {
      const tiles=all('#content .tile-primary');
      const cards=tiles.map(tile=>{
        const bg=getComputedStyle(tile).backgroundColor;
        const text=[...tile.querySelectorAll('.tile-heading,.tile-body h2,.tile-footer a')];
        const color=rgb(bg);
        return {blue:!!color&&color[2]>color[0]&&color[2]>color[1],contrast:Math.min(...text.map(el=>contrast(getComputedStyle(el).color,bg))),white:text.every(el=>getComputedStyle(el).color==='rgb(255, 255, 255)')};
      });
      // Classic blue tiles with high-contrast white text; other dark surfaces stay neutral.
      const dark=document.documentElement.classList.contains('ccp-admin-dark');
      const map=all('#ccp-world-map .ccp-world-map-region').map(el=>luminance(getComputedStyle(el).fill));
      const grid=all('.codecart-dashboard-chart svg line').map(el=>luminance(getComputedStyle(el).stroke));
      const chartLabels=all('.codecart-dashboard-chart svg text').map(el=>{
        const bg=getComputedStyle(el.closest('.panel-body')).backgroundColor;
        return contrast(getComputedStyle(el).fill,bg);
      });
      const darkPass=!dark || map.length>0&&grid.length>0&&chartLabels.length>0&&Math.max(...map)<=.38&&Math.max(...grid)<=.2&&Math.min(...chartLabels)>=4.5;
      add(id,cards.length>=4&&cards.every(c=>c.blue&&c.white&&c.contrast>=4.5)&&darkPass,
        {cards:cards.map(c=>({blue:c.blue,white:c.white,contrast:round(c.contrast)})),dark, darkMapMax:dark?round(Math.max(0,...map)*100)/100:null,darkGridMax:dark?round(Math.max(0,...grid)*100)/100:null,darkChartContrast:dark&&chartLabels.length?round(Math.min(...chartLabels)):null});
    } else if (id === 'palette-row-actions') {
      const table='#content :is(#form-product,#form-category,#form-article,#form-information,#form-manufacturer) .table > tbody';
      const actions=all(table+' > tr > td > a.ccp-icon-action:is(.btn-primary,.btn-success)');
      if (one(table)) {
        const accent=getComputedStyle(one('#content')).getPropertyValue('--ccp-admin-accent').trim() || '#0b6fd3';
        const probe=document.createElement('span');
        probe.style.color=accent;
        document.body.append(probe);
        const blue=getComputedStyle(probe).color;
        probe.remove();
        const green='rgb(36, 163, 91)';
        const views=actions.filter(el=>el.querySelector('.fa-eye'));
        const edits=actions.filter(el=>el.querySelector('.fa-pencil'));
        const badges=all('.ccp-qpf-quantity-value > .label-success');
        const exact=(el,bg)=>{
          const style=getComputedStyle(el), box=r(el);
          return style.backgroundColor===bg && style.color==='rgb(255, 255, 255)' &&
            contrast(style.color,bg)>=3 && near(box.width,innerWidth<768?35:30)&&near(box.height,innerWidth<768?35:30);
        };
        const stockOk=badges.every(el=>{
          const style=getComputedStyle(el);
          const stockGreen='rgb(22, 130, 68)';
          return style.backgroundColor===stockGreen && style.color==='rgb(255, 255, 255)' && style.textShadow==='none' && contrast(style.color,stockGreen)>=4.5;
        });
        add(id,views.length>0&&views.length===edits.length&&views.every(el=>exact(el,green))&&edits.every(el=>exact(el,blue))&&stockOk,
          {views:views.length,edits:edits.length,stock:badges.length,stockOk,viewColor:views.length&&getComputedStyle(views[0]).backgroundColor,editColor:edits.length&&getComputedStyle(edits[0]).backgroundColor});
        continue;
      }
      const controls=all('#content :is(.codecart-scheduler-actions,.codecart-queue-actions) :is(a,button).btn');
      const accent=getComputedStyle(one('#content')).getPropertyValue('--ccp-admin-accent').trim() || '#0b6fd3';
      const probe=document.createElement('span');
      probe.style.setProperty('transition','none','important');
      probe.style.setProperty('color',accent,'important');
      document.body.append(probe);
      const blue=getComputedStyle(probe).color;
      probe.remove();
      const colors={primary:blue,success:'rgb(36, 163, 91)',warning:'rgb(179, 107, 0)',danger:'rgb(196, 49, 53)'};
      const inconsistent=controls.map(el=>{
        const kind=Object.keys(colors).find(key=>el.classList.contains('btn-'+key));
        const style=getComputedStyle(el), box=r(el);
        const ratio=contrast(style.color,style.backgroundColor);
        const pass=el.classList.contains('ccp-icon-action') && kind && style.backgroundColor===colors[kind] &&
          style.color==='rgb(255, 255, 255)' && ratio>=3 && near(box.width,innerWidth<768?35:30) && near(box.height,innerWidth<768?35:30);
        return pass?null:{className:el.className,background:style.backgroundColor,expected:colors[kind],color:style.color,contrast:round(ratio),size:[round(box.width),round(box.height)]};
      }).filter(Boolean);
      const scheduler=one('.codecart-scheduler-table');
      const container=scheduler?.closest('.table-responsive');
      const fits=!container||container.scrollWidth<=container.clientWidth+1;
      add(id,controls.length>0&&inconsistent.length===0&&fits,{count:controls.length,inconsistent,fits});
    } else if (id === 'search-reduced-motion') {
      const field=document.querySelector('#oc-search-input'), example=document.querySelector('#oc-search-example');
      const base=field?.getAttribute('data-base-placeholder');
      const reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      add(id,reduced&&!!base&&field.getAttribute('placeholder')===base&&field.getAttribute('aria-label')===base&&example&&!example.classList.contains('is-visible'),
        {reduced,staticHint:!!base&&field.getAttribute('placeholder')===base,accessibleName:!!base&&field.getAttribute('aria-label')===base,exampleVisible:example?.classList.contains('is-visible')});
    } else if (id === 'manager-header') {
      const a=r(one('#filemanager #ccp-manager-settings')), b=r(one('#filemanager .ccp-modal-actions>.close'));
      const gear=r(one('#filemanager #ccp-manager-settings > i')), cross=r(one('#filemanager .ccp-modal-actions>.close > svg'));
      const centered=(box,icon)=>box&&icon&&near(box.x+box.width/2,icon.x+icon.width/2,0.5)&&near(box.y+box.height/2,icon.y+icon.height/2,0.5);
      add(id,pair(a,b)&&a.width>=(innerWidth<768?39:35)&&a.height>=(innerWidth<768?39:35)&&gap(a,b)>=8&&pair(gear,cross)&&centered(a,gear)&&centered(b,cross),
        {settings:describe(a),close:describe(b),gear:describe(gear),cross:describe(cross),gap:a&&b?round(gap(a,b)):null});
    } else if (id === 'manager-watermark') {
      const a=r(one('#filemanager [data-option="watermark"]')), b=r(one('#ccp-watermark-selected'));
      add(id,a&&b&&b.height>=(innerWidth<768?43:35)&&near(a.left,b.left)&&near(a.right,b.right)&&b.top-a.bottom>=6,
        {input:describe(a),button:describe(b),gap:a&&b?round(b.top-a.bottom):null});
    } else if (id === 'manager-footer') {
      const [a,b]=all('#filemanager .ccp-settings-actions>.btn').map(r);
      add(id,pair(a,b)&&a.height>=(innerWidth<768?43:35)&&gap(a,b)>=10,
        {save:describe(a),close:describe(b),gap:a&&b?round(gap(a,b)):null});
    } else if (id === 'manager-fields') {
      const a=r(one('#filemanager [data-option="max_width"]')), b=r(one('#filemanager [data-option="max_height"]'));
      const c=r(one('#filemanager [data-option="position"]')), d=r(one('#filemanager [data-option="watermark_size"]'));
      add(id,pair(a,b)&&pair(c,d)&&near(gap(a,b),gap(c,d))&&gap(c,d)>=10,
        {dimensions:[describe(a),describe(b)],position:[describe(c),describe(d)]});
    } else if (id === 'product-actions') {
      const actions=all('#content.ccp-main-ui-product-list .page-header .pull-right>.btn').map(r);
      const rows=[];
      for(const rect of actions){
        let row=rows.find(x=>near(x[0].top,rect.top));
        if(!row){row=[];rows.push(row);}
        row.push(rect);
      }
      const horizontal=rows.flatMap(row=>row.slice(1).map((b,i)=>gap(row[i],b)));
      const vertical=rows.slice(1).map((row,i)=>row[0].top-rows[i][0].bottom);
      const widths=actions.map(a=>a.width), heights=actions.map(a=>a.height);
      add(id,actions.length>=3&&actions.every(a=>a.width>=43&&a.height>=43&&near(a.width,widths[0])&&near(a.height,heights[0]))&&horizontal.every(x=>near(x,8))&&vertical.every(x=>near(x,8)),
        {count:actions.length,widths:widths.map(round),heights:heights.map(round),horizontal:horizontal.map(round),vertical:vertical.map(round)});
    } else if (id === 'search-controls') {
      const a=r(one('#product-search #input-search')), b=r(one('#product-search select[name=category_id]'));
      add(id,a&&b&&near(a.width,b.width)&&near(a.height,b.height)&&near(a.left,b.left)&&near(b.top-a.bottom,12),
        {search:describe(a),category:describe(b),gap:a&&b?round(b.top-a.bottom):null});
    } else if (id === 'search-checkboxes') {
      const sub=one('#product-search input[name=sub_category]'), desc=one('#product-search input[name=description]');
      const a=r(sub),b=r(desc),al=r(sub?.closest('label')),bl=r(desc?.closest('label'));
      add(id,a&&b&&al&&bl&&near(a.left,b.left)&&near(a.top+a.height/2,al.top+al.height/2)&&near(b.top+b.height/2,bl.top+bl.height/2)&&near(bl.top-al.bottom,12),
        {sub:describe(a),description:describe(b),gap:al&&bl?round(bl.top-al.bottom):null});
    } else if (id === 'search-action') {
      const a=r(one('#product-search #input-search')), b=r(one('#product-search #button-search'));
      const hint=r(one('#product-search .ccp-search-hint'));
      add(id,a&&b&&b.height>=43&&near(a.left,b.left)&&near(a.right,b.right)&&(!hint||hint.top-b.bottom>=10),
        {search:describe(a),button:describe(b),hintGap:b&&hint?round(hint.top-b.bottom):null});
    } else if (id === 'installer-tables') {
      const tables=all('.cc-status-table');
      const bad=tables.flatMap((t,i)=>{
        const c=t.parentElement, bounds=r(c);
        const overflow=c.scrollWidth>c.clientWidth+2||[...t.querySelectorAll('th,td')].some(cell=>cell.scrollWidth>cell.clientWidth+2);
        const statuses=[...t.querySelectorAll('tbody tr td:last-child')].every(cell=>{
          const a=r(cell), b=r(cell.querySelector('.cc-state'))||a;
          return a.right<=bounds.right+2&&b.right<=bounds.right+2&&b.left>=bounds.left-2;
        });
        return overflow||!statuses?[i+1]:[];
      });
      add(id,tables.length===5&&bad.length===0,{tables:tables.length,overflow:bad});
    } else if (id === 'installer-heading-words') {
      const heads=all('.cc-status-table th');
      const split=[];
      for(const th of heads){
        const walker=document.createTreeWalker(th,NodeFilter.SHOW_TEXT);
        while(walker.nextNode()){
          const node=walker.currentNode;
          for(const match of node.textContent.matchAll(/\S+/gu)){
            const range=document.createRange();
            range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
            const lines=[...range.getClientRects()];
            if(lines.length>1&&lines.some(line=>!near(line.top,lines[0].top)))split.push(match[0]);
          }
        }
      }
      add(id,heads.length>=13&&split.length===0,{headers:heads.length,split});
    }
  }
  return checks;
}

export function candidateGeometryFailures(state) {
  const expected=expectedGeometryChecks(state?.name,state?.metrics?.cssViewport ?? state?.metrics?.viewport);
  if (!expected.length) return [];
  const results=state.metrics.geometry;
  if (!Array.isArray(results)) return ['Missing required geometry measurements'];
  const failures=[];
  for(const id of expected){
    const hits=results.filter(item=>item?.id===id);
    if(hits.length!==1||hits[0].pass!==true) failures.push('Geometry: '+id+' ('+JSON.stringify(hits[0]?.detail??'missing')+')');
  }
  return failures;
}
