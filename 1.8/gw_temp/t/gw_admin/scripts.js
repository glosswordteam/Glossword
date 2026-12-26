/* Collapsed objects */
var ar_coll_obj = new Array();
function collapse_all() {
	for (i = 0, length1 = ar_coll_obj.length; i < length1; i++) {
		gw_getElementById("co-" + ar_coll_obj[i]).style.display = "none";
		gw_getElementById("ci-" + ar_coll_obj[i]).src = path_img + "collapse_off.png";
	}
}
function uncollapse_all(is_save) {
	/* saves state */
	if (is_save) {
		is_cookie = fetch_cookie("gw_collapse");
		/* do not save state if already set */
		if (is_cookie != null) {
			/* check states */
			collapsed = is_cookie.split("\n");
			/* array elements in Javascript are stored in random order */
			for (i = 0, length1 = ar_coll_obj.length; i < length1; i++) {
				for (i2 = 0, length2 = collapsed.length; i2 < length2; i2++) {
					if (collapsed[i2] == ar_coll_obj[i]) {
						gw_getElementById("co-" + ar_coll_obj[i]).style.display = "none";
						gw_getElementById("ci-" + ar_coll_obj[i]).src = path_img + "collapse_off.png";
					}
				}
			}
		}
		else
		{
			for (i = 0, length1 = ar_coll_obj.length; i < length1; i++) {
				gw_getElementById("co-" + ar_coll_obj[i]).style.display = "none";
				toggle_collapse(ar_coll_obj[i]);
			}
		}
	}
	else
	{
		/* just open all collapsed objects, unsaved state */
		for (i = 0, length1 = ar_coll_obj.length; i < length1; i++) {
			gw_getElementById("co-" + ar_coll_obj[i]).style.display = "block";
			gw_getElementById("ci-" + ar_coll_obj[i]).src = path_img + "collapse_on.png";
		}
	}
}
function toggle_collapse(id_obj)
{
	if (!is_regexp) {
		return false;
	}
	obj = gw_getElementById("co-" + id_obj);
	img = gw_getElementById("ci-" + id_obj);
	if (!obj) {
		if (img) {
			img.style.display = "none";
		}
		return false;
	}
	if (obj.style.display == "none") {
		obj.style.display = "";
		save_collapsed(id_obj, false);
		if (img) {
			img_re = new RegExp("_off\\.png$");
			img.src = img.src.replace(img_re, '_on.png');
		}
	}
	else {
		obj.style.display = "none";
		save_collapsed(id_obj, true);
		if (img) {
			img_re = new RegExp("\\_on.png$");
			img.src = img.src.replace(img_re, '_off.png');
		}
	}
	return false;
}
function save_collapsed(id_obj, addcollapsed)
{
	var collapsed = fetch_cookie("gw_collapse");
	var tmp = new Array();
	if (collapsed != null) {
		collapsed = collapsed.split("\n");
		for (i2 = 0, length2 = collapsed.length; i2 < length2; i2++) {
			if (collapsed[i2] != id_obj && collapsed[i2] != "") {
				tmp[tmp.length] = collapsed[i2];
			}
		}
	}
	if (addcollapsed) {
		tmp[tmp.length] = id_obj;
	}
	expires = new Date();
	expires.setTime(expires.getTime() + (1000 * 86400 * 365));
	set_cookie("gw_collapse", tmp.join("\n"), expires);
}




/* User administration */
function setCheckboxesUser(is_check)
{
	items = document.forms["vbform"]["arPost[is_permissions][]"];
	if (items.length == undefined)
	{
		len = 1;
		items.checked = is_check;
	}
	else
	{
		len = items.length;
		for (i = 0, s = len; i < s; i++) {
			items[i].checked = is_check;
		}
	}
	return false;
}

function setCheckboxesDict(is_check, ar)
{
	ardict = ar.split(",");
	for (i = 0; i < ardict.length; i++) {
		gw_getElementById('arPost_dictionaries_' + ardict[i] + '_').checked = is_check;
	}
	return false;
}

function setCheckboxesPerm(id)
{
	ar = new Array();
	ar[1] = new Array(0,1,2,9);
	ar[2] = new Array(0,1,2,7,9);
	ar[3] = new Array(0,1,2,4);
	ar[4] = new Array(0,1,2,4,5,6,7,8,9,10,11,14);
	for (i = 0; i < arPerm.length; i++)
	{
		if (ar[id] == undefined)
		{
			gw_getElementById('arPost_' + arPerm[i] + '_').checked = false;
		}
		else
		{
			gw_getElementById('arPost_' + arPerm[i] + '_').checked = false;
			for (i2 = 0; i2 < ar[id].length; i2++)
			{
				gw_getElementById('arPost_' + arPerm[ar[id][i2]] + '_').checked = true;
			}
		}
	}
	return false;
}

function is_allow_checkbox(e, id)
{
	if (gw_getElementById(id).value == '')
	{
		e.checked = false;
	}
}


/* Search results */
function term_selected(id)
{
	term_update_selection();
	return false;
}
/* check/uncheck all */
function term_check(is_check)
{
	var items = document.forms['term-browse']['arPost[ar_id][]'];
	var item_count = items.length == undefined ? 1 : items.length;
	for (var i = 0; i < items.length; i++) {
		items[i].checked = is_check;
	}
	if (items.length == undefined) {
		items.checked = is_check;
	}
	term_update_selection(is_check ? item_count : 0);
	return false;
}

function term_update_selection(selected_count) {
	var items = document.forms['term-browse']['arPost[ar_id][]'];
	var page_toggle = gw_getElementById('term-select-page');
	var dictionary_toggle = gw_getElementById('term-is-all');
	var item_count = items.length == undefined ? 1 : items.length;
	var selected = 0;
	for (var i = 0; i < item_count; i++) {
		var item = items.length == undefined ? items : items[i];
		if (item.checked) {
			selected++;
		}
		item.disabled = dictionary_toggle.checked;
	}
	if (typeof selected_count == 'number') {
		selected = selected_count;
	}
	var has_selection = dictionary_toggle.checked || selected > 0;
	var selected_total = dictionary_toggle.checked ? parseInt(gw_getElementById('term-dictionary-count').innerHTML, 10) || 0 : selected;
	gw_getElementById('term-selection-row').classList.toggle('is-on', has_selection);
	gw_getElementById('term-selected-count').innerHTML = selected_total;
	gw_getElementById('term-all-dictionary').classList.toggle('is-on', dictionary_toggle.checked);
	var status_actions = [
		'arPost[selected_term_status_0]',
		'arPost[selected_term_status_2]',
		'arPost[selected_term_status_4]',
		'arPost[selected_term_status_1]',
		'arPost[selected_term_on]',
		'arPost[selected_term_off]',
		'arPost[selected_term_remove]'
	];
	for (var action_i = 0; action_i < status_actions.length; action_i++) {
		var action_field = document.forms['term-browse'][status_actions[action_i]];
		if (action_field) {
			action_field.disabled = !has_selection;
		}
	}
	var move_dictionary = gw_getElementById('term-move-dictionary');
	if (move_dictionary) {
		move_dictionary.disabled = !has_selection;
	}
	page_toggle.disabled = dictionary_toggle.checked;
	page_toggle.checked = !dictionary_toggle.checked && item_count > 0 && selected == item_count;
	page_toggle.indeterminate = !dictionary_toggle.checked && selected > 0 && selected < item_count;
	return false;
}

function term_clear_selection() {
	gw_getElementById('term-is-all').checked = false;
	term_check(false);
	return false;
}

function term_select_dictionary(dictionary_toggle) {
	if (dictionary_toggle.checked && !window.confirm(gw_getElementById('term-is-all-confirm').value)) {
		dictionary_toggle.checked = false;
	}
	if (dictionary_toggle.checked) {
		term_check(false);
	}
	term_update_selection();
	return false;
}

function term_move_dictionary(dictionary_select) {
	if (dictionary_select.value == '') {
		return false;
	}
	if (dictionary_select.value == dictionary_select.getAttribute('data-source-dict')) {
		dictionary_select.value = '';
		return false;
	}
	var items = document.getElementsByName('arPost[ar_id][]');
	var dictionary_toggle = gw_getElementById('term-is-all');
	var selected = 0;
	for (var i = 0; i < items.length; i++) {
		if (items[i].checked) {
			selected++;
		}
	}
	if (!dictionary_toggle.checked && selected == 0) {
		dictionary_select.value = '';
		return false;
	}
	var move_action = document.createElement('input');
	move_action.type = 'hidden';
	move_action.name = 'arPost[selected_term_move]';
	move_action.value = '1';
	document.forms['term-browse'].appendChild(move_action);
	document.forms['term-browse'].submit();
	return false;
}
/* Show or hide the password typed into the field linked to the "eye" button */
function gw_toggle_password(button) {
	var password = document.getElementById(button.getAttribute('data-input-id'));
	var is_hidden = password.type == 'password';
	password.type = is_hidden ? 'text' : 'password';
	button.className = is_hidden ? button.className + ' is-visible' : button.className.replace(' is-visible', '');
	button.setAttribute('aria-pressed', is_hidden ? 'true' : 'false');
	button.title = is_hidden ? button.getAttribute('data-label-hide') : button.getAttribute('data-label-show');
	button.setAttribute('aria-label', button.title);
}
/* Lock the submit buttons marked with data-wait while the form is being sent; they show a spinner */
function gw_submit_wait(form) {
	if (form.getAttribute('data-sending')) {
		return false;
	}
	form.setAttribute('data-sending', '1');
	var buttons = form.querySelectorAll('[data-wait]');
	for (var i = 0; i < buttons.length; i++) {
		buttons[i].disabled = true;
		buttons[i].className += ' is-waiting';
		buttons[i].setAttribute('aria-busy', 'true');
	}
	return true;
}
/* Send a form with AJAX. The server runs the same save handler and answers
   with JSON when the X-Requested-With header is present. */
function gw_admin_ajax_form(form, submitter) {
	var data = new FormData(form);
	if (submitter && submitter.name) {
		data.append(submitter.name, submitter.value);
	}
	var method = (form.getAttribute('method') || 'post').toUpperCase();
	var action = form.getAttribute('action') || window.location.href;
	return fetch(action, {
		method: method,
		body: data,
		credentials: 'same-origin',
		headers: {'X-Requested-With': 'XMLHttpRequest'}
	}).then(function (response) {
		var type = response.headers.get('Content-Type') || '';
		if (type.indexOf('application/json') === -1) {
			return {ok: false, json: false, status: response.status};
		}
		return response.json().then(function (payload) {
			return {
				ok: response.ok && payload && payload.status === 'ok',
				json: true,
				status: response.status,
				data: payload
			};
		});
	});
}
/* Show the quick-save status as a floating toast at the top side. */
function gw_quick_save_status(form, text, isError) {
	if (typeof gw_toast === 'function') {
		if (text) {
			gw_toast(text, isError);
		}
		return;
	}
	var holder = form.parentNode;
	var box = holder ? holder.getElementsByClassName('gw-quick-save-status')[0] : null;
	if (!box && holder) {
		box = document.createElement('div');
		box.className = 'gw-quick-save-status';
		box.setAttribute('role', 'status');
		box.setAttribute('aria-live', 'polite');
		holder.appendChild(box);
	}
	if (!box) {
		return;
	}
	box.className = 'gw-quick-save-status' + (isError ? ' is-error' : '');
	box.textContent = text || '';
	box.style.display = text ? '' : 'none';
}
/* Lock the quick-save button and show the same spinner as the login form. */
function gw_quick_save_wait(button, is_waiting) {
	if (!button) {
		return;
	}
	button.disabled = is_waiting;
	if (is_waiting) {
		if ((' ' + button.className + ' ').indexOf(' is-waiting ') === -1) {
			button.className += ' is-waiting';
		}
	} else {
		button.className = button.className.replace(/\s*\bis-waiting\b/, '');
	}
}
/* Submit normally when the answer is a page instead of JSON. */
function gw_quick_save_fallback(form, submitter) {
	if (submitter && submitter.name) {
		var hidden = document.createElement('input');
		hidden.type = 'hidden';
		hidden.name = submitter.name;
		hidden.value = submitter.value;
		form.appendChild(hidden);
	}
	form.submit();
}
document.addEventListener('submit', function (event) {
	var form = event.target;
	if (!form || form.tagName !== 'FORM') {
		return;
	}
	if (form.getAttribute('data-quick-sending')) {
		event.preventDefault();
		return;
	}
	if (!window.fetch || typeof FormData === 'undefined') {
		return;
	}
	var submitter = event.submitter || null;
	if (!submitter && document.activeElement && document.activeElement.form === form) {
		submitter = document.activeElement;
	}
	if (!submitter || submitter.getAttribute('data-quick-save') !== '1') {
		return;
	}
	event.preventDefault();
	form.setAttribute('data-quick-sending', '1');
	gw_quick_save_wait(submitter, true);
	gw_quick_save_status(form, '', false);
	gw_admin_ajax_form(form, submitter).then(function (result) {
		form.removeAttribute('data-quick-sending');
		gw_quick_save_wait(submitter, false);
		if (!result.json) {
			/* A normal page answer, such as validation errors. */
			gw_quick_save_fallback(form, submitter);
			return;
		}
		var data = result.data || {};
		gw_quick_save_status(form, data.message || '', data.status !== 'ok');
	}).catch(function () {
		form.removeAttribute('data-quick-sending');
		gw_quick_save_wait(submitter, false);
		gw_quick_save_status(form, submitter.getAttribute('data-error') || '', true);
	});
});
/* A page restored with the "Back" button keeps the locked state: unlock it */
window.addEventListener('pageshow', function (e) {
	if (!e.persisted) {
		return;
	}
	var forms = document.querySelectorAll('form[data-sending]');
	for (var i = 0; i < forms.length; i++) {
		forms[i].removeAttribute('data-sending');
		var buttons = forms[i].querySelectorAll('[data-wait]');
		for (var j = 0; j < buttons.length; j++) {
			buttons[j].disabled = false;
			buttons[j].className = buttons[j].className.replace(' is-waiting', '');
			buttons[j].removeAttribute('aria-busy');
		}
	}
});
