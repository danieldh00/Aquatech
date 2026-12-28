// Menu of the shop on a wide screen. A group opens on hover, and with the keyboard (Enter, space) or a tap on its heading; Escape
// closes it. Submenus open to the right, and to the left only when there is no room in the screen. Without this script a group
// opens on hover and on focus, always to the right (the CSS default).

/**
 * Puts a flyout (already visible by hover or focus) on the left when it falls outside the screen on the right.
 * @param {HTMLElement} list The list that opens (`.nav-drop`).
 * @returns {void}
 */
function fitDropdown(list) {
  list.classList.remove('fly-left', 'drop-left');
  const isFly = list.classList.contains('nav-fly');
  const side = isFly ? 'fly-left' : 'drop-left';
  // A submenu follows the direction of the menu it hangs in (otherwise it covers that menu), unless there is no room for it.
  const parent = list.parentElement && list.parentElement.closest('.nav-drop');
  const parentLeft = isFly && parent && (parent.classList.contains('fly-left') || parent.classList.contains('drop-left'));
  if (parentLeft) list.classList.add(side);
  const box = list.getBoundingClientRect();
  if (box.width === 0) return;
  if (parentLeft) {
    if (box.left < 0) list.classList.remove(side);
  } else if (box.right > document.documentElement.clientWidth) list.classList.add(side);
}

/**
 * Fits the flyouts below a part of the menu when the pointer or the focus enters it.
 * @param {Event} event The mouseover or focusin event.
 * @returns {void}
 */
function onMenuEnter(event) {
  const item = event.target.closest('.nav-group, .has-sub');
  if (item) fitItem(item);
}

/**
 * Fits the list of one part of the menu and the submenus in it.
 * @param {HTMLElement} item The group or the category with subcategories.
 * @returns {void}
 */
function fitItem(item) {
  const list = item.querySelector(':scope > .nav-drop');
  if (!list) return;
  fitDropdown(list);
  // A submenu in a menu that opens to the left opens to the left too; otherwise first to the right.
  for (const nested of list.querySelectorAll('.nav-fly')) nested.classList.toggle('fly-left', list.classList.contains('fly-left') || list.classList.contains('drop-left'));
}

/**
 * Fits the flyouts that stay open (by the keyboard) again after the screen changed.
 * @returns {void}
 */
function onResize() {
  for (const list of document.querySelectorAll('.nav-group.open > .nav-drop, .has-sub:focus-within > .nav-drop')) fitDropdown(list);
}

/**
 * Opens or closes a group. A closed group also stays closed under the pointer (`dismissed`), until the pointer leaves it.
 * @param {HTMLElement} group The group (`.nav-group`).
 * @param {boolean} open Whether it opens.
 * @returns {void}
 */
function setOpen(group, open) {
  group.classList.toggle('open', open);
  group.classList.toggle('dismissed', !open && group.matches(':hover'));
  group.querySelector('.nav-heading').setAttribute('aria-expanded', String(open));
  if (open) fitItem(group);
}

/**
 * Makes the heading of a group a button that opens and closes its list.
 * @param {HTMLElement} group The group (`.nav-group`).
 * @returns {void}
 */
function setUpGroup(group) {
  const heading = group.querySelector('.nav-heading');
  heading.setAttribute('role', 'button');
  heading.setAttribute('aria-expanded', 'false');
  heading.addEventListener('click', () => setOpen(group, !group.classList.contains('open')));
  heading.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault();
    setOpen(group, !group.classList.contains('open'));
  });
  group.addEventListener('focusout', (event) => {
    if (group.classList.contains('open') && !group.contains(event.relatedTarget)) setOpen(group, false);
  });
  group.addEventListener('mouseleave', () => group.classList.remove('dismissed'));
}

/**
 * Closes the open menu with Escape: the group with the focus (which goes back to its heading) and the one under the pointer.
 * @param {KeyboardEvent} event The key.
 * @returns {void}
 */
function onEscape(event) {
  if (event.key !== 'Escape') return;
  for (const group of document.querySelectorAll('.nav-group')) {
    const focused = group.classList.contains('open') && group.contains(document.activeElement);
    if (!group.classList.contains('open') && !group.matches(':hover')) continue;
    if (focused) group.querySelector('.nav-heading').focus();
    setOpen(group, false);
  }
}

const bar = document.querySelector('.nav-bar');
if (bar) {
  // From here on a group no longer opens by focus alone (winkel.css): Tab goes from group to group.
  bar.classList.add('by-button');
  for (const group of bar.querySelectorAll('.nav-group')) setUpGroup(group);
}
window.addEventListener('resize', onResize);
document.addEventListener('mouseover', onMenuEnter);
document.addEventListener('focusin', onMenuEnter);
document.addEventListener('keydown', onEscape);
