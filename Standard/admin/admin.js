'use strict';

const csrf = document.querySelector('meta[name="csrf"]').content;
const LANGS = [['en', 'English'], ['ja', '日本語'], ['ne', 'नेपाली'], ['ko', '한국어'], ['vi', 'Tiếng Việt'], ['zh', '中文']];
const SITE_FIELDS = [
  ['phone', 'Phone', 'tel'],
  ['email', 'Email', 'email'],
  ['instagram', 'Instagram link (https://…)', 'url'],
  ['line', 'LINE link (https://…)', 'url'],
  ['facebook', 'Facebook link (https://…)', 'url'],
  ['address', 'Address (used for the map)', 'text'],
  ['name', 'Restaurant name', 'text'],
  ['reservation', 'Reservation page link (https://…) – leave empty if none yet', 'url'],
  ['mapEmbed', 'Google Maps embed link (optional – the address is used if empty)', 'url'],
  ['siteUrl', 'Website address (https://…) for search engines', 'url'],
  ['analyticsId', 'Google Analytics ID (G-XXXXXXXXXX)', 'text'],
  ['heroImage', 'Home hero photo (assets/hero.jpg or https://…) – optional', 'text'],
  ['heroVideo', 'Home hero video (assets/hero.mp4 or https://…) – optional', 'text'],
];

const clone = (value) => JSON.parse(JSON.stringify(value ?? {}));
const blank = () => Object.fromEntries(LANGS.map(([code]) => [code, '']));
const firstName = (obj) => obj?.en || obj?.ja || Object.values(obj || {}).find(Boolean) || '';

const state = {
  site: { phone: '', email: '', instagram: '', line: '', facebook: '', address: '', name: '', reservation: '', mapEmbed: '', siteUrl: '', analyticsId: '', heroImage: '', heroVideo: '', gallery: [], ...clone(window.SITE_CONFIG) },
  menu: { categories: clone(window.MENU_DATA).categories ?? [] },
};

const DAY_LABELS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const hours = (state.site.hours = state.site.hours || {});
hours.days = Array.from({ length: 7 }, (_, i) => ({ open: true, from: '11:00', to: '22:00', ...(hours.days?.[i] || {}) }));
hours.notice = { ...blank(), ...(hours.notice || {}) };

const statusEl = document.getElementById('status');
const saveBtn = document.getElementById('save');
const shopEl = document.getElementById('shop');
const hoursEl = document.getElementById('hours');
const menuEl = document.getElementById('menu');

let dirty = false;
let counter = 0;
const nextId = () => `f${++counter}`;
const openNodes = new WeakSet();

const setStatus = (text, kind = '') => {
  statusEl.textContent = text;
  statusEl.className = kind;
};
const markDirty = () => {
  dirty = true;
  setStatus('Unsaved changes');
};

const h = (tag, attrs = {}, ...children) => {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs)) {
    if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
    else if (key === 'class') node.className = value;
    else if (value === true) node.setAttribute(key, '');
    else if (value !== false && value != null) node.setAttribute(key, value);
  }
  node.append(...children.flat().filter((child) => child != null && child !== false));
  return node;
};

const field = (text, control) => {
  const id = nextId();
  control.id = id;
  return h('div', { class: 'field' }, h('label', { for: id }, text), control);
};

const textInput = (obj, key, { type = 'text', rows = 0 } = {}) => {
  const control = rows ? h('textarea', { rows }) : h('input', { type });
  control.value = obj[key] ?? '';
  control.addEventListener('input', () => {
    obj[key] = control.value;
    markDirty();
  });
  return control;
};

const priceInput = (item) => {
  const control = h('input', { type: 'number', min: 0, step: 1, inputmode: 'numeric' });
  control.value = item.price ?? 0;
  control.addEventListener('input', () => {
    item.price = Math.max(0, Math.round(Number(control.value) || 0));
    markDirty();
  });
  return control;
};

const checkbox = (text, checked, onChange) => {
  const box = h('input', { type: 'checkbox' });
  box.checked = checked;
  box.addEventListener('change', () => {
    onChange(box.checked);
    markDirty();
  });
  return h('label', { class: 'check' }, box, ' ', text);
};

const langGroup = (title, parent, key, rows = 0) => {
  parent[key] = { ...blank(), ...(parent[key] || {}) };
  return h('fieldset', { class: 'langs' }, h('legend', {}, title),
    LANGS.map(([code, name]) => field(name, textInput(parent[key], code, { rows }))));
};

const linesGroup = (title, parent, key) => {
  parent[key] = { ...Object.fromEntries(LANGS.map(([code]) => [code, []])), ...(parent[key] || {}) };
  return h('fieldset', { class: 'langs' }, h('legend', {}, title),
    LANGS.map(([code, name]) => {
      const area = h('textarea', { rows: 4 });
      area.value = (parent[key][code] || []).join('\n');
      area.addEventListener('input', () => {
        parent[key][code] = area.value.split('\n').map((line) => line.trim()).filter(Boolean);
        markDirty();
      });
      return field(`${name} (one line each)`, area);
    }));
};

const imageField = (item, prop = 'image', target = 'menu') => {
  const preview = h('img', { class: 'thumb', alt: '', width: 96, height: 96 });
  const hint = h('span', { class: 'hint' });
  const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp' });
  const remove = h('button', {
    type: 'button',
    class: 'btn small',
    onclick: () => {
      item[prop] = '';
      markDirty();
      refresh();
    },
  }, 'Remove photo');

  const refresh = () => {
    preview.hidden = !item[prop];
    remove.hidden = !item[prop];
    if (item[prop]) preview.src = `../${item[prop]}`;
  };

  file.addEventListener('change', async () => {
    const chosen = file.files[0];
    if (!chosen) return;
    hint.textContent = 'Uploading…';
    try {
      const body = new FormData();
      body.append('image', chosen);
      body.append('target', target);
      const response = await fetch('upload.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(data.error || 'Upload failed.');
      item[prop] = data.path;
      markDirty();
      hint.textContent = 'Photo added. Press Save to publish.';
    } catch (error) {
      hint.textContent = error.message;
    }
    file.value = '';
    refresh();
  });

  refresh();
  return h('div', { class: 'field image-field' }, h('span', { class: 'label' }, 'Photo (optional, max 5 MB)'),
    preview, file, remove, hint);
};

const renderHours = () => {
  const rows = hours.days.map((day, i) => {
    const from = h('input', { type: 'time', 'aria-label': `${DAY_LABELS[i]} opening time` });
    const to = h('input', { type: 'time', 'aria-label': `${DAY_LABELS[i]} closing time` });
    from.value = day.from;
    to.value = day.to;
    const sync = () => {
      from.disabled = !day.open;
      to.disabled = !day.open;
    };
    from.addEventListener('input', () => { day.from = from.value; markDirty(); });
    to.addEventListener('input', () => { day.to = to.value; markDirty(); });
    const openBox = checkbox('Open', day.open, (on) => { day.open = on; sync(); });
    sync();
    return h('div', { class: 'hours-row' }, h('strong', { class: 'day' }, DAY_LABELS[i]), openBox,
      h('span', { class: 'times' }, from, ' – ', to));
  });
  hoursEl.replaceChildren(
    ...rows,
    langGroup('Special notice shown under the hours (for example: Closed Dec 31 – Jan 3)', hours, 'notice', 2),
  );
};

const galleryEl = document.getElementById('gallery-admin');
state.site.gallery = Array.isArray(state.site.gallery) ? state.site.gallery.filter((g) => g && g.src) : [];
function renderGallery() {
  const rows = state.site.gallery.map((photo, i) => h('div', { class: 'item card-body' },
    imageField(photo, 'src', 'gallery'),
    h('div', { class: 'tools' },
      h('button', { type: 'button', class: 'btn small', onclick: () => galleryMove(i, -1) }, '←'),
      h('button', { type: 'button', class: 'btn small', onclick: () => galleryMove(i, 1) }, '→'),
      h('button', { type: 'button', class: 'btn small danger', onclick: () => {
        if (!confirm('Delete this photo?\n(Nothing is published until you press Save.)')) return;
        state.site.gallery.splice(i, 1); markDirty(); renderGallery();
      } }, 'Delete'))));
  const add = h('button', { type: 'button', class: 'btn', onclick: () => {
    if (state.site.gallery.length >= 24) return alert('The gallery can hold up to 24 photos.');
    state.site.gallery.push({ src: '' }); markDirty(); renderGallery();
  } }, '+ Add photo');
  galleryEl.replaceChildren(...rows, add);
}
function galleryMove(i, step) {
  const list = state.site.gallery, t = i + step;
  if (t < 0 || t >= list.length) return;
  [list[i], list[t]] = [list[t], list[i]]; markDirty(); renderGallery();
}

const move = (list, index, step) => {
  const target = index + step;
  if (target < 0 || target >= list.length) return;
  [list[index], list[target]] = [list[target], list[index]];
  markDirty();
  renderMenu();
};

const removeAt = (list, index, what) => {
  if (!confirm(`Delete "${what}"?\n(Nothing is published until you press Save.)`)) return;
  list.splice(index, 1);
  markDirty();
  renderMenu();
};

const toolbar = (list, index, what) => h('div', { class: 'tools' },
  h('button', { type: 'button', class: 'btn small', 'aria-label': 'Move up', onclick: () => move(list, index, -1) }, '↑'),
  h('button', { type: 'button', class: 'btn small', 'aria-label': 'Move down', onclick: () => move(list, index, 1) }, '↓'),
  h('button', { type: 'button', class: 'btn small danger', onclick: () => removeAt(list, index, what) }, 'Delete'));

const rememberOpen = (details, obj) => {
  details.open = openNodes.has(obj);
  details.addEventListener('toggle', () => (details.open ? openNodes.add(obj) : openNodes.delete(obj)));
};

const itemCard = (category, item, index, isCourse) => {
  const title = h('span', { class: 'sum-name' }, firstName(item.name) || 'New item');
  const nameGroup = langGroup('Name', item, 'name');
  nameGroup.addEventListener('input', () => {
    title.textContent = firstName(item.name) || 'New item';
  });

  const body = h('div', { class: 'card-body' }, nameGroup, field('Price (¥)', priceInput(item)));

  if (isCourse) {
    body.append(
      checkbox('Show the "Popular" badge', Boolean(item.featured), (on) => { item.featured = on; }),
      langGroup('Note (for example time or number of people)', item, 'note'),
      linesGroup('What is included', item, 'includes'),
    );
  } else {
    item.tags = Array.isArray(item.tags) ? item.tags : [];
    const tag = (key, text) => checkbox(text, item.tags.includes(key), (on) => {
      item.tags = item.tags.filter((t) => t !== key);
      if (on) item.tags.push(key);
    });
    body.append(
      langGroup('Description', item, 'desc', 2),
      h('div', { class: 'row' }, tag('veg', 'Vegetarian'), tag('spicy', 'Spicy')),
      imageField(item),
    );
  }

  const details = h('details', { class: 'item' }, h('summary', {}, title), body,
    toolbar(category.items, index, firstName(item.name) || 'this item'));
  rememberOpen(details, item);
  return details;
};

const categoryCard = (category, index) => {
  const isCourse = category.type === 'course';
  category.items = Array.isArray(category.items) ? category.items : [];

  const title = h('span', { class: 'sum-name' }, firstName(category.name) || 'New category');
  const nameGroup = langGroup('Category name', category, 'name');
  nameGroup.addEventListener('input', () => {
    title.textContent = firstName(category.name) || 'New category';
  });

  const items = h('div', { class: 'items' },
    category.items.map((item, i) => itemCard(category, item, i, isCourse)));

  const add = h('button', {
    type: 'button',
    class: 'btn',
    onclick: () => {
      const item = isCourse
        ? { name: blank(), price: 0, featured: false, note: blank(), includes: Object.fromEntries(LANGS.map(([code]) => [code, []])) }
        : { name: blank(), desc: blank(), price: 0, tags: [], image: '' };
      category.items.push(item);
      openNodes.add(item);
      markDirty();
      renderMenu();
    },
  }, isCourse ? '+ Add course' : '+ Add dish');

  const details = h('details', { class: 'category' },
    h('summary', {}, title, isCourse ? h('span', { class: 'badge' }, 'Course') : null),
    h('div', { class: 'card-body' }, nameGroup, items, add),
    toolbar(state.menu.categories, index, firstName(category.name) || 'this category'));
  rememberOpen(details, category);
  return details;
};

function renderMenu() {
  menuEl.replaceChildren(...state.menu.categories.map(categoryCard));
}

const addCategory = (isCourse) => {
  const category = { id: `cat-${Date.now().toString(36)}`, name: blank(), items: [] };
  if (isCourse) category.type = 'course';
  state.menu.categories.push(category);
  openNodes.add(category);
  markDirty();
  renderMenu();
};

const save = async () => {
  saveBtn.disabled = true;
  setStatus('Saving…');
  try {
    const response = await fetch('save.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ ...state, site: { ...state.site, gallery: state.site.gallery.filter((g) => g.src) } }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || 'Save failed.');
    dirty = false;
    setStatus(data.remaining == null ? 'Saved. The website is updated.' : `Saved. The website is updated. Updates left this month: ${data.remaining}`, 'ok');
  } catch (error) {
    setStatus(error.message, 'error');
  } finally {
    saveBtn.disabled = false;
  }
};

shopEl.replaceChildren(...SITE_FIELDS.map(([key, text, type]) => field(text, textInput(state.site, key, { type }))));
renderHours();
renderMenu();
renderGallery();

saveBtn.addEventListener('click', save);
document.getElementById('add-category').addEventListener('click', () => addCategory(false));
document.getElementById('add-course').addEventListener('click', () => addCategory(true));
window.addEventListener('beforeunload', (event) => {
  if (!dirty) return;
  event.preventDefault();
  event.returnValue = '';
});
