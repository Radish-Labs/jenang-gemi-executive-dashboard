const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const admin = fs.readFileSync(path.join(root, 'admin.js'), 'utf8');
const dashboard = fs.readFileSync(path.join(root, 'dashboard', 'index.php'), 'utf8');
const styles = fs.readFileSync(path.join(root, 'admin.css'), 'utf8');
const pageStyles = fs.readFileSync(path.join(root, 'ed4', 'pages.css'), 'utf8');
const platformHelperStart = admin.indexOf('const dailyPlatformOptionsFromData');
const platformHelperEnd = admin.indexOf('const renderDailyPlatformOptions', platformHelperStart);
const { dailyPlatformOptionsFromData } = new Function(
  `${admin.slice(platformHelperStart, platformHelperEnd)}\nreturn { dailyPlatformOptionsFromData };`
)();

assert.deepEqual(
  dailyPlatformOptionsFromData({ accounts: [
    { key: 'baggos:first', platform: 'Baggos' },
    { key: 'shopee:main', platform: 'Shopee' },
    { key: 'baggos:second', platform: 'Baggos' }
  ] }),
  [{ key: 'baggos', label: 'Baggos' }, { key: 'shopee', label: 'Shopee' }],
  'Platform options must be deduplicated from the loaded account data.'
);

assert(
  dashboard.includes('data-daily-platform-options')
    && !dashboard.includes('name="platforms[]"')
    && !admin.includes('DAILY_PLATFORM_LABELS')
    && /const dailyPlatformOptionsFromData = \(dailyData\)[\s\S]*?dailyData\?\.accounts[\s\S]*?account\?\.key[\s\S]*?platforms\.set/.test(admin),
  'Adding Daily columns must derive every platform option from existing loaded Daily accounts without hardcoded choices.'
);
assert(
  dashboard.includes('data-daily-platform-name name="column_name"')
    && dashboard.includes('data-daily-column-remove-dialog')
    && dashboard.includes('data-daily-column-remove-pin')
    && dashboard.includes('data-daily-column-edit-dialog')
    && dashboard.includes('Edit column name'),
  'The Daily UI must collect a column name, support later renaming, and show a PIN-protected removal confirmation.'
);
// The Dialogs board's "Protected change · PIN" sheet: a named question, six PIN boxes, one red action.
const removeDialog = dashboard.slice(dashboard.indexOf('data-daily-column-remove-dialog'), dashboard.indexOf('</dialog>', dashboard.indexOf('data-daily-column-remove-dialog')));
const pinDigits = removeDialog.match(/<input[^>]*data-daily-pin-digit[^>]*>/g) || [];
assert(
  removeDialog.includes('Remove the “<span data-daily-column-remove-name>')
    && removeDialog.includes('” column?')
    && removeDialog.includes('Its numbers leave the Daily sheet. Enter the dashboard PIN to confirm.')
    && !removeDialog.includes('Protected change')
    && !removeDialog.includes('Are you sure?')
    && removeDialog.includes('Check PIN and remove')
    && removeDialog.includes('Keep column')
    && /<input type="hidden" name="pin"[^>]*data-daily-column-remove-pin/.test(removeDialog)
    && removeDialog.includes('role="alert" data-daily-column-remove-error'),
  'The removal dialog must ask to remove the named column, show the board copy and keep one hidden PIN field for the check.'
);
assert(
  pinDigits.length === 6
    && pinDigits.every((input) => input.includes('inputmode="numeric"') && input.includes('pattern="[0-9]*"') && !input.includes('name=')),
  'The PIN must be six separate numeric boxes that never submit on their own.'
);
assert(
  /box\.addEventListener\('input'[\s\S]*?focusDailyPinDigit\(index \+ 1\)/.test(admin)
    && /event\.key === 'Backspace' && !box\.value && index > 0[\s\S]*?focusDailyPinDigit\(index - 1\)/.test(admin)
    && /box\.addEventListener\('paste'[\s\S]*?clipboardData[\s\S]*?spreadDailyPin\(/.test(admin)
    && admin.includes("dailyRefs.removePin.value = dailyRefs.removePinDigits.map((box) => box.value).join('')"),
  'The PIN boxes must advance on input, step back on Backspace, take a pasted code, and feed the hidden pin field.'
);
assert(
  admin.includes("new FormData(form).getAll('platforms[]')")
    && admin.includes('const candidate = `${platform} / ${name}`;')
    && admin.includes("body: JSON.stringify({ action: 'verify_remove', pin })")
    && admin.includes('data-daily-edit-platform')
    && admin.includes('state.daily.customPlatforms = state.daily.customPlatforms.map'),
  'The Daily handlers must add named columns, rename them afterward, and verify the PIN before removal.'
);
assert(
  /await requestJson\(dailyColumnsEndpoint,[\s\S]*?const removalKey = dailyAccountFromCustomName\(name\)\.key;[\s\S]*?persistDailyCustomPlatforms\(\)/.test(admin),
  'A manual column must remain in local storage unless server-side PIN verification succeeds.'
);
assert(
  styles.includes('.daily-platform-options input:checked + span')
    && styles.includes('.daily-platform-chip-actions button')
    && pageStyles.includes('dialog.daily-column-remove-dialog')
    && /\.daily-pin-boxes \{[^}]*grid-template-columns: repeat\(6,/.test(pageStyles)
    && pageStyles.includes('.daily-pin-boxes.is-bad input { box-shadow: 0 0 0 1px var(--ed-red); }')
    && /@media \(pointer: coarse\) \{\s*\.daily-pin-boxes input \{ min-width: 44px;/.test(pageStyles),
  'The dynamic multi-select, edit controls, and protected removal dialog (six PIN boxes, 44px on touch) must be styled.'
);

console.log('daily-columns-ui-test: ok');
