// Writes one row per enrolment sent by Moodle's Event Trigger (tool_trigger).
// Paste in the sheet: Extensions > Apps Script. Deploy as a web app (execute as me, access: anyone).
function doPost(e) {
  var book = SpreadsheetApp.getActiveSpreadsheet();
  var sheet = book.getSheetByName('tool_trigger') || book.insertSheet('tool_trigger');
  if (sheet.getLastRow() === 0) {
    sheet.appendRow(['Name', 'Email', 'Course', 'Date']);
  }
  var p = e.parameter;
  var when = Utilities.formatDate(new Date(Number(p.when) * 1000), 'Africa/Cairo', 'dd/MM/yyyy HH:mm');
  sheet.appendRow([text(p.name), text(p.email), text(p.course), when]);
  return ContentService.createTextOutput('ok');
}

// A name that starts like a formula must stay text.
function text(value) {
  value = String(value || '').slice(0, 200);
  return /^[=+\-@]/.test(value) ? "'" + value : value;
}
