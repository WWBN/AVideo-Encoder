const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("The selectable HLS tile and label share the full format name and playlist extension", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_formats.php"), 'utf8');
    assert.ok(source.includes("<div class=\"radio-tile\" title=\"HTTP Live Streaming (HLS, .m3u8)\">\n                <div class=\"icon fly-icon\">\n                    <i class=\"fas fa-stream\" aria-hidden=\"true\"></i>\n                </div>\n                <label for=\"inputAutoHLS\" class=\"radio-tile-label\" title=\"HTTP Live Streaming (HLS, .m3u8)\">HLS</label>"));
});

test("The selectable WEBM tile and label share the format name and file extension", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/index_formats.php"), 'utf8');
    assert.ok(source.includes("<div class=\"radio-tile\" title=\"WebM (.webm)\">\n                <div class=\"icon fly-icon\">\n                    <i class=\"fas fa-film\" aria-hidden=\"true\"></i>\n                </div>\n                <label for=\"inputAutoWebm\" class=\"radio-tile-label\" title=\"WebM (.webm)\">WEBM</label>"));
});
