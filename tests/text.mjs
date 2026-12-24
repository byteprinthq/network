// The names and the two lines of the server list: node tests/text.mjs
import assert from 'node:assert/strict';
import { read, wrap } from '../src/motd.ts';
import { fits, isHost, short } from '../src/names.ts';

const lines = (text, style) => read(text, style).map((line) => line.map((piece) => [piece.text, piece.color]));
assert.deepEqual(lines('<gold>Harbour</gold>\nNew', 'mini'), [[['Harbour', '#ffaa00']], [['New', '#aaaaaa']]]);
assert.deepEqual(lines('<#09add3>A <red>b</red> c', 'mini'), [[['A ', '#09add3'], ['b', '#ff5555'], [' c', '#09add3']]]);
assert.deepEqual(lines('a<br>b<newline>c', 'mini').length, 2);
assert.deepEqual(lines('<nothing>x</b> \\<red>', 'mini').flat().map(([text]) => text).join(''), '<nothing>x <red>');
assert.deepEqual(lines('<gradient:#000000:#ffffff>abc</gradient>', 'mini'), [[['a', '#000000'], ['b', '#808080'], ['c', '#ffffff']]]);
assert.deepEqual(lines('&6Har&lbour&r x\n§7Old &z', 'codes'), [[['Har', '#ffaa00'], ['bour', '#ffaa00'], [' x', '#aaaaaa']], [['Old ', '#aaaaaa'], ['&z', '#aaaaaa']]]);
assert.equal(read('&6a&lb', 'codes')[0][1].bold, true);
assert.deepEqual(read('', 'mini'), [[]]);
assert.deepEqual(wrap('one two', 4, 7, 'red', 'mini'), { text: 'one <red>two</red>', from: 9, to: 12 });
assert.equal(wrap('one two', 4, 7, 'bold', 'codes').text, 'one &ltwo&r');

assert.equal(short('Harbour Hub', []), 'harbour-hub');
assert.equal(short('Harbour Hub', ['harbour-hub', 'harbour-hub-2']), 'harbour-hub-3');
assert.equal(short('Überleben & Café', []), 'u-berleben-cafe');
assert.equal(short('خادم', ['server']), 'server-2');
assert.equal(fits(short('x'.repeat(200), [])), true);
for (const no of ['', 'try', 'a b', '-a', 'a"b', 'a\nb', 'a'.repeat(31)]) assert.equal(fits(no), false, no);
for (const yes of ['a.example.com', 'x1.de']) assert.equal(isHost(yes), true, yes);
for (const no of ['a', 'a b.com', 'a.com/x', 'a..com', '-a.com', 'a.com:1']) assert.equal(isHost(no), false, no);
console.log('text: all right');
