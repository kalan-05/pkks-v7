(() => {
  'use strict';

  const $ = id => document.getElementById(id);
  const state = JSON.parse($('initial').textContent);
  const form = $('editor');
  const fields = $('fields');
  const files = new Map();
  let draft = structuredClone(state.data);
  let dirty = false;
  let busy = false;
  let matrix = '';
  let pending = false;
  let paymentFile = null;
  let newer = null;

  function node(parent, tag, text = '', cls = '') {
    const el = document.createElement(tag);
    el.textContent = text;
    el.className = cls;
    parent.append(el);
    return el;
  }
  function button(parent, text, fn, cls = 'editor-plain') {
    const b = node(parent, 'button', text, cls);
    b.type = 'button';
    b.addEventListener('click', fn);
    return b;
  }
  function group(parent, title) {
    const card = node(parent, 'section', '', 'editor-box');
    node(card, parent === fields || parent.parentNode === fields ? 'h2' : 'h3', title);
    return node(card, 'div', '', 'editor-grid');
  }
  function hint(parent, text) {
    return node(parent, 'p', text, 'editor-help editor-wide');
  }
  function status(msg, error = false) {
    $('status').textContent = msg;
    $('status').classList.toggle('editor-error', error);
  }
  function change() {
    dirty = true;
    status(newer ? 'Сравните версии перед сохранением' : 'Есть несохранённые изменения', !!newer);
  }
  function field(parent, obj, key, title, type = 'text', opts = null) {
    const label = node(parent, 'label', '', 'editor-field');
    label.classList.toggle('editor-wide', ['area','lines','url'].includes(type));
    node(label, 'span', title);
    const el = node(label, opts ? 'select' : ['area','lines'].includes(type) ? 'textarea' : 'input');
    el.dataset.key = key;
    if (opts) {
      for (const [v, t] of opts) el.add(new Option(t, v));
    } else if (el.tagName === 'INPUT') {
      el.type = type;
      if (type === 'number') { el.min = 1; el.max = 9999; }
    }
    if (type === 'checkbox') {
      el.checked = !!obj[key];
      label.classList.add('editor-check');
    } else {
      el.value = type === 'lines' ? (obj[key] || []).join('\n') : obj[key] ?? '';
    }
    el.addEventListener('input', () => {
      obj[key] = type === 'checkbox' ? el.checked : type === 'lines' ? el.value.split('\n') : el.value;
      change();
    });
    return el;
  }
  const words = {
    company:'Полное наименование', short:'Сокращённое наименование', legal:'Юридический адрес, если указан отдельно',
    address:'Фактический адрес в реквизитах', office:'Адрес офиса для посетителей', inn:'ИНН', kpp:'КПП', ogrn:'ОГРН', okpo:'ОКПО',
    account:'Расчётный счёт', bank:'Наименование банка', correspondent:'Корреспондентский счёт', bic:'БИК',
    director:'Генеральный директор', tax:'Сведения о налогообложении', vat:'Единый текст об НДС для реквизитов и прайса',
    phone:'Основной телефон', otherPhone:'Дополнительный телефон', phoneNote:'Пояснение к телефону', email:'Электронная почта',
    days:'Дни работы для поиска (1 — пн, 7 — вс)', opens:'Начало работы', closes:'Конец работы', schedule:'Режим работы на сайте',
    plan:'Ссылка на схему входа', route:'Маршрут в Яндекс Картах', extra:'Дополнительные сведения',
    motto:'Надпись в шапке', hero1:'Заголовок, первая строка', hero2:'Заголовок, вторая строка', sub1:'Подзаголовок, первая строка', sub2:'Подзаголовок, вторая строка',
    about:'О нас', aboutLead:'Описание конторы', history:'История', historyLead:'Введение в историю', license:'Номер лицензии', licenseDate:'Дата лицензии',
    licenseBody:'Описание лицензии', services:'Услуги', servicesLead:'Введение в услуги', prices:'Цена', priceLead:'Пояснение к прайсу', priceHeader:'Заголовок тарифов',
    noteHeader:'Заголовок примечаний', details:'Реквизиты', payment:'Оплата услуг', contacts:'Контакты', footer:'Описание в подвале',
    navigation:'Заголовок навигации', copyright:'Надпись перед названием организации', developer:'Подпись разработчика',
    pageTitle:'Заголовок страницы', meta:'Описание страницы', social:'Описание для социальных сетей'
  };
  function block(title, keys) {
    const box = group(fields,title);
    for (const k of keys.split(' ')) {
      let type = 'text';
      if (/^(company|legal|address|office|tax|vat|extra|meta|social|licenseBody|.*Lead|.*Body)$/.test(k)) type='area';
      if (['route','plan'].includes(k)) type='url';
      if (k==='email') type='email';
      if (['opens','closes'].includes(k)) type='time';
      field(box,draft,k,words[k],type);
    }
    return box;
  }

  function organization() {
    block('Организация','company short director legal address inn kpp ogrn okpo');
    block('Банковские реквизиты','account bank correspondent bic');
    const tax = block('Налоги и реквизиты','tax');
    if (!state.data.vat) {
      hint(tax,'Сейчас в прайсе — ' + state.vat[0]);
      hint(tax,'Сейчас в реквизитах — ' + state.vat[1]);
      hint(tax,'Оставьте поле ниже пустым, чтобы сохранить обе прежние формулировки. После согласования один текст появится и в прайсе, и в реквизитах.');
    }
    field(tax,draft,'vat',words.vat,'area');
    field(tax,draft,'extra',words.extra,'area');
    const contacts = block('Контакты и проезд','phone otherPhone phoneNote email office plan route');
    hint(contacts,'Если маршрут не указан, кнопка откроет Яндекс Карты с адресом офиса.');
    hint(contacts,'При переезде попросите технического администратора обновить схему проезда. Если адрес не совпадает со схемой, на сайте останутся только кнопки маршрута и схемы входа.');
    block('Время работы','days opens closes schedule');
  }
  function texts() {
    block('Первый экран','motto hero1 hero2 sub1 sub2 about aboutLead');
    block('История конторы','history historyLead license licenseDate licenseBody');
    for (let i=1; i<=4; i++) {
      const box=group(fields,'Факт '+i);
      field(box,draft,'fact'+i,'Значение');
      field(box,draft,'factNote'+i,'Пояснение');
    }
    for (let i=1; i<=8; i++) {
      const box=group(fields,'Событие '+i);
      for (const [suffix,title] of [['Date','Дата или период'],['Title','Заголовок события'],['Body','Текст события']]) {
        field(box,draft,'event'+i+suffix,title,suffix==='Body'?'area':'text');
      }
    }
    block('Разделы сайта','services servicesLead prices priceLead priceHeader noteHeader details payment contacts');
    const bottom=block('Подвал сайта','footer navigation copyright developer');
    ['О нас','Услуги','Цена','Реквизиты','Контакты'].forEach((t,i)=>field(bottom,draft,'footer'+i,'Ссылка «'+t+'»'));
    hint(block('Поиск и социальные сети','pageTitle meta social'),'В этих полях {название} и {телефон} берутся из раздела «Реквизиты и контакты».');
  }

  function fresh(rows, values) {
    return {id:'new-'+crypto.getRandomValues(new Uint32Array(3)).join('-'), visible:true,
      sortOrder: Math.min(9999, 10+Math.max(0,...rows.map(r=>Number(r.sortOrder)||0))), ...values};
  }
  function list(parent, rows, title, addLabel, initial, fill) {
    const wrap=node(parent,'div','','editor-wide editor-list');
    rows.forEach((row,i)=>{
      const box=group(wrap,title+' '+(i+1));
      box.parentNode.dataset.item = row.id;
      field(box,row,'sortOrder','Порядок','number');
      field(box,row,'visible','Показывать на сайте','checkbox');
      fill(box,row);
      button(box,'Удалить: '+title.toLowerCase()+' '+(i+1),()=>{
        if (!confirm('Удалить запись «'+(row.title||row.fullName||title)+'»? Изменение вступит в силу после сохранения.')) return;
        if (rows===draft.categories) draft.prices.forEach(p=>{if(p.category===row.id) p.category='';});
        files.delete(row.id);
        rows.splice(i,1);
        change();
        render();
      }, 'editor-plain editor-danger');
    });
    button(wrap,addLabel,()=>{
      const row=fresh(rows,structuredClone(initial));
      rows.push(row); change(); render();
      fields.querySelector('[data-item="'+CSS.escape(row.id)+'"] input[type=text]')?.focus();
    },'pkks-admin-button pkks-admin-button--secondary');
  }
  function selectFile(box, title, callback) {
    const lbl=node(box,'label','','editor-field editor-wide');
    node(lbl,'span',title);
    const input=node(lbl,'input');
    input.type='file';
    input.accept='image/jpeg,image/png,image/webp';
    input.addEventListener('change',()=>{
      const f=input.files[0];
      if (!f) return;
      if (!['image/jpeg','image/png','image/webp'].includes(f.type) || f.size>3145728) {
        input.value=''; status('Выберите JPEG, PNG или WebP до 3 МБ.',true); return;
      }
      callback(f);
    });
  }
  function picture(parent, path, alt) {
    const image=node(parent,'img','','editor-image');
    image.alt=alt;
    if(path instanceof File) {
      image.src=URL.createObjectURL(path);
      image.onerror=()=>URL.revokeObjectURL(image.src);
    } else image.src=path.startsWith('blob:')?path:'/'+path;
    return image;
  }
  function team() {
    hint(fields,'Каждая строка образования выводится на сайте. Фото и текст сохраняются вместе. Новое изображение появится после сохранения.');
    list(fields,draft.employees,'Сотрудник','Добавить сотрудника',{fullName:'',position:'',education:[]},(box,row)=>{
      field(box,row,'fullName','ФИО');
      field(box,row,'position','Должность');
      field(box,row,'education','Образование — по одному пункту в строке','lines');
      field(box,row,'qualification','Квалификация','area');
      field(box,row,'description','Профессиональные сведения','area');
      const preview=node(box,'div','','editor-wide');
      const show=()=>{
        release(preview);preview.replaceChildren();
        const path=files.get(row.id)||row.photo;
        if (!path||row.removePhoto) { hint(preview,'Фотография не выбрана'); return; }
        picture(preview,path,'Предпросмотр фотографии');
        button(preview,'Удалить фото',()=>{
          if (!confirm('Убрать фотографию из карточки?')) return;
          files.delete(row.id);row.removePhoto=true;change();show();
          box.querySelector('[type=file]').value='';
        },'editor-plain editor-danger');
      };
      show();
      selectFile(box,'Загрузить или заменить фото · до 3 МБ',file=>{
        files.set(row.id,file);row.removePhoto=false;change();show();
      });
      field(box,row,'photoAlt','Описание фотографии');
      field(box,row,'photoTitle','Подсказка фотографии');
    });
  }
  function services() {
    list(fields,draft.serviceGroups,'Категория','Добавить категорию услуг',{cards:[]},(box,row)=>{
      field(box,row,'title','Название категории','area');
      list(box,row.cards,'Услуга','Добавить услугу',{items:[]},(group,card)=>{
        field(group,card,'title','Название услуги');
        field(group,card,'items','Описание и пункты — по одному в строке','lines');
      });
    });
  }
  function prices() {
    const vat=group(fields,'НДС');
    hint(vat,state.vat || 'Текст не указан');
    if (state.owner) node(vat,'a','Редактировать единый текст об НДС','editor-wide').href='/admin/organization.php';
    hint(fields,'Строки без выбранной категории остаются в основном списке. Удаление категории вернёт её тарифы в основной список.');
    list(fields,draft.categories,'Категория','Добавить категорию цен',{},(box,row)=>{
      const input=field(box,row,'title','Название категории');
      input.addEventListener('input',()=>{
        for(const opt of fields.querySelectorAll('select[data-key=category] option')) {
          if(opt.value===row.id) opt.textContent=row.title;
        }
      });
    });
    list(fields,draft.prices,'Тариф','Добавить строку прайса',{mode:'fixed',unit:'',category:''},(box,row)=>{
      field(box,row,'title','Название услуги');
      field(box,row,'category','Категория','text',[['','Основной список'],...draft.categories.map(c=>[c.id,c.title||'Новая категория'])]);
      row.mode ??= 'text';
      const mode=field(box,row,'mode','Вариант стоимости','text',[['fixed','Фиксированная сумма'],['from','Цена от'],['agreement','По договорённости'],['text','Текст']]);
      const price=field(box,row,'price','Стоимость');
      const unit=field(box,row,'unit','Единица измерения');
      const update=()=>{price.disabled=unit.disabled=mode.value==='agreement';};
      mode.addEventListener('change',update); update();
      field(box,row,'description','Пояснение','area');
    });
    const notes=group(fields,'Примечания');
    field(notes,draft,'notes','Каждое примечание с новой строки. Текст об НДС добавляется отдельно.','lines');
  }

  // Читаем только сетку чистого кода. Адрес и совпадение проверяет сервер.
  async function readGrid(file) {
    const image=await createImageBitmap(file);
    try {
      const canvas=document.createElement('canvas');
      const scale=Math.min(1,1600/Math.max(image.width,image.height));
      const w=canvas.width=Math.round(image.width*scale),h=canvas.height=Math.round(image.height*scale);
      const ctx=canvas.getContext('2d',{willReadFrequently:true});
      ctx.fillStyle='#fff';ctx.fillRect(0,0,w,h);ctx.drawImage(image,0,0,w,h);
      const bytes=ctx.getImageData(0,0,w,h).data;
      const dark=(x,y)=>{
        const i=(Math.floor(y)*w+Math.floor(x))*4;
        return bytes[i]+bytes[i+1]+bytes[i+2]<384;
      };
      let l=w,r=0,t=h,b=0;
      for(let y=0;y<h;y++) for(let x=0;x<w;x++) if(dark(x,y)){
        l=Math.min(l,x);r=Math.max(r,x);t=Math.min(t,y);b=Math.max(b,y);
      }
      const dx=r-l+1,dy=b-t+1;
      if(dx<21||Math.abs(dx-dy)>dx*.03) throw Error();
      for(let size=21;size<=57;size+=4) {
        const bit=(x,y)=>dark(l+dx*(x+.5)/size,t+dy*(y+.5)/size)?'1':'0';
        const find=(x,y)=>[0,1,2,3,4,5,6].map(i=>bit(x+i,y+3)).join('')==='1011101';
        if(!find(0,0)||!find(size-7,0)||!find(0,size-7)) continue;
        return Array.from({length:size},(_,y)=>Array.from({length:size},(_,x)=>bit(x,y)).join('')).join('');
      }
      throw Error();
    } finally { image.close(); }
  }
  function payment() {
    const box=group(fields,'Банковская ссылка');
    hint(box,state.data.url);
    hint(box,'Ссылка и получатель не меняются. Загрузите квадратное изображение кода из банка без подписей, рамок и логотипов.');
    const pane=node(box,'div','','editor-wide');
    if(draft.image) picture(pane,draft.image,'Сохранённый банковский код');
    const message=hint(box,'Загрузка не отправляет изображение сторонним сервисам.');
    selectFile(box,'Банковский код · PNG, JPEG или WebP',async file=>{
      paymentFile=file;pending=true;matrix='';change();release(pane);pane.replaceChildren();picture(pane,file,'Новый банковский код');
      message.textContent='Проверяем совпадение…';
      lock(true);
      try {
        const bits=await readGrid(file);
        const body=new FormData();body.set('inspect','1');body.set('matrix',bits);
        const reply=await request(body);
        if(!reply.match) throw Error();
        matrix=bits;message.textContent='Код проверен. Адрес совпадает с платёжной ссылкой.';
      } catch(e) {
        message.textContent=e.reason||'Код не распознан. Выберите чёткий квадратный оригинал без надписей.';
        status('Код не принят. Выберите другой файл или отмените изменения.',true);
      } finally {lock(false);}
    });
    field(box,draft,'enabled','Показывать проверенный QR-код на всех устройствах','checkbox');
    hint(box,'Если отключить показ, оплата по QR-коду на сайте будет недоступна. Банковская ссылка сохранится, перехода по ней не будет.');
  }

  function release(parent) {
    for(const img of parent.querySelectorAll('img[src^=blob]')) URL.revokeObjectURL(img.src);
  }
  function render() {
    release(fields);
    fields.replaceChildren();
    ({team,prices,services,organization,texts,payment})[state.section]();
  }
  function lock(value) {
    busy=value;
    fields.inert=value;
    form.querySelectorAll('button').forEach(el=>el.disabled=value);
  }
  function dialog(title) {
    $('dialog-title').textContent=title;
    release($('dialog-body'));
    $('dialog-body').replaceChildren();
    $('review').showModal();
    return $('dialog-body');
  }
  function preview() {
    const body=dialog('Предпросмотр · '+state.title);
    for (const item of fields.querySelectorAll('h2,h3,.editor-field,img,.editor-help')) {
      if (item.tagName==='IMG') {
        // У предпросмотра свой адрес файла, не зависящий от миниатюры формы.
        const file=paymentFile || files.get(item.closest('[data-item]')?.dataset.item);
        picture(body,file || item.getAttribute('src').replace(/^\//,''),item.alt);
        continue;
      }
      const el=item.querySelector('input,select,textarea');
      if(!el){node(body,item.tagName==='P'?'p':'h3',item.textContent);continue;}
      if(el.disabled||el.type==='file') continue;
      const value=el.type==='checkbox'?(el.checked?'Да':'Нет'):el.selectedOptions?el.selectedOptions[0]?.textContent:el.value;
      if(value) node(body,'p',item.querySelector('span').textContent+' — '+value);
    }
  }
  function reset(snapshot=state) {
    Object.assign(state,snapshot);draft=structuredClone(state.data);
    files.clear();matrix='';pending=false;paymentFile=null;dirty=false;newer=null;
    $('conflict').hidden=true;render();
  }
  async function request(body) {
    body.set('csrf_token',form.elements.csrf_token.value);
    const r=await fetch(location.pathname,{method:'POST',body,redirect:'error',signal:AbortSignal.timeout(45000)});
    const reply=await r.json();
    if(reply.error) throw {reason:reply.error};
    if(!r.ok&&!reply.conflict) throw Error();
    return reply;
  }
  function showConflict(current) {
    newer=current;
    const panel=$('conflict');panel.hidden=false;panel.replaceChildren();
    node(panel,'h2','Опубликована более новая версия');
    hint(panel,'Ваш черновик остался в форме. Сверьте его с новой версией. Повторное сохранение заменит весь раздел, включая чужие изменения.');
    const currentPanel=node(panel,'details');
    node(currentPanel,'summary','Показать опубликованные значения');
    const mine=draft;
    draft=structuredClone(current.data);
    const held=[...fields.children];
    const heldFiles=new Map(files);files.clear();
    render();
    for(const el of fields.querySelectorAll('button,input[type=file]')) el.remove();
    for(const el of fields.querySelectorAll('input,textarea,select')) el.disabled=true;
    currentPanel.append(...fields.children);
    fields.replaceChildren(...held);draft=mine;
    for(const [k,v] of heldFiles) files.set(k,v);
    button(panel,'Открыть новую версию без моего черновика',()=>{
      if(confirm('Отменить все мои несохранённые изменения?')) {reset(current);status('Открыта опубликованная версия');}
    });
    button(panel,'Я сверил версии. Повторить сохранение',()=>{
      if(confirm('Заменить опубликованный раздел значениями вашей формы?')) save('',current.revision);
    });
    status('Обнаружен конфликт. Черновик не потерян.',true);
    panel.scrollIntoView({block:'center'});
  }
  async function save(restore='',revision=state.revision) {
    if(busy) return;
    if(newer&&revision===state.revision) { $('conflict').scrollIntoView({block:'center'});return; }
    if(!restore && pending && !matrix) {status('Сначала загрузите подходящий код или отмените выбор.',true);return;}
    if(restore&&!confirm('Заменить раздел выбранной версией? Текущие опубликованные значения будут сохранены в резерве.'))return;
    if(state.section==='payment'&&!confirm('Подтвердите, что получатель и назначение проверены в банке. Применить настройки оплаты?'))return;
    if(state.section==='organization'&&!restore&&draft.vat!==state.data.vat&&!confirm('Применить один текст об НДС к прайсу, реквизитам и документу?'))return;
    const body=new FormData();
    body.set('revision',revision);body.set('restore',restore);
    if(state.section==='payment') body.set('confirm','yes');
    if(!restore) {
      body.set('content',JSON.stringify(draft));
      if(matrix) body.set('matrix',matrix);
      for(const [id,file] of files) {
        body.set('uploads['+id+']','1');body.set('image_'+id,file);
      }
    }
    lock(true);status('Сохраняем…');
    try {
      const reply=await request(body);
      if(reply.conflict) {showConflict(reply.conflict);return;}
      if(!reply.revision)throw Error();
      reset(reply);status(restore?'Предыдущая версия восстановлена':'Изменения сохранены и опубликованы');
    } catch(e) {status(e.reason||'Нет ответа сервера. Сохраните вкладку открытой и повторите попытку. Черновик остался в форме.',true);}
    finally {lock(false);}
  }

  form.addEventListener('submit',e=>{e.preventDefault();save();});
  form.addEventListener('invalid',()=>status('Проверьте выделенное поле. Данные остались в форме.',true),true);
  $('preview').onclick=preview;
  $('close').onclick=()=>$('review').close();
  $('cancel').onclick=()=>{
    if(!dirty||confirm('Отменить несохранённые изменения?')) {reset(newer||state);status('Изменения отменены');}
  };
  $('history').onclick=()=>{
    if(dirty||newer) {status('Сначала сохраните или отмените черновик.',true);return;}
    const body=dialog('Предыдущие версии');
    hint(body,'Время создания резервных копий указано по Москве. Сначала показаны последние.');
    if(!Object.keys(state.versions).length) hint(body,'Версии появятся после первого сохранения.');
    for (const [name,date] of Object.entries(state.versions)) {
      button(body,'Восстановить · '+date,()=>{$('review').close();save(name);});
    }
  };
  addEventListener('beforeunload',e=>{if(dirty||busy){e.preventDefault();e.returnValue='';}});
  render();
})();
