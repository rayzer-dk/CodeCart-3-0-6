// Fixed geometry contracts for native CodeCart components, in CSS pixels.
// The same measurements run against the reference and the candidate; only
// the candidate must meet the new contract. Nothing depends on screenshot colors.
export function expectedGeometryChecks(name, viewport) {
  if (name === 'admin-dashboard' || ['admin-language-en','admin-language-uk'].includes(name) && viewport >= 768) return ['search-reduced-motion'];
  if (name === 'admin-product-image-manager') return ['manager-header'];
  if (name === 'admin-image-manager-settings') return ['manager-header','manager-watermark','manager-footer','manager-fields'];
  if (['admin-products','admin-dark-products','admin-language-en','admin-language-uk'].includes(name) && viewport < 768) return ['product-actions'];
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
  for (const id of ids) {
    if (id === 'search-reduced-motion') {
      const field=document.querySelector('#oc-search-input'), example=document.querySelector('#oc-search-example');
      const base=field?.getAttribute('data-base-placeholder');
      const reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      add(id,reduced&&!!base&&field.getAttribute('placeholder')===base&&field.getAttribute('aria-label')===base&&example&&!example.classList.contains('is-visible'),
        {reduced,staticHint:!!base&&field.getAttribute('placeholder')===base,accessibleName:!!base&&field.getAttribute('aria-label')===base,exampleVisible:example?.classList.contains('is-visible')});
    } else if (id === 'manager-header') {
      const a=r(one('#filemanager #ccp-manager-settings')), b=r(one('#filemanager .ccp-modal-actions>.close'));
      add(id,pair(a,b)&&a.width>=(innerWidth<768?39:35)&&a.height>=(innerWidth<768?39:35)&&gap(a,b)>=8,
        {settings:describe(a),close:describe(b),gap:a&&b?round(gap(a,b)):null});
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
