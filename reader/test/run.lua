-- lua reader/test/run.lua   (from the repository root, Lua 5.4 or 5.5)
package.path = 'reader/app/?.lua;reader/test/?.lua;' .. package.path
local host = require('host')

local LOCK, APP = 'reader/app/lockscreen.lua', 'reader/app/index.lua'
local NOW = 1791184860 -- 2026-10-05 08:21 in London, an hour ahead of UTC
local CONFIG = 'url=https://example.test/api/reader/screen\ntoken=abc123\n'
local failed, count = 0, 0

local function test(name, fn)
  count = count + 1
  local ok, err = pcall(fn)
  if not ok then failed = failed + 1; print('FAIL ' .. name .. '\n     ' .. tostring(err)) end
end
local function has(text, want) assert(text:find(want, 1, true), 'no "' .. want .. '" in:\n' .. text) end
local function lacks(text, bad) assert(not text:find(bad, 1, true), 'unexpected "' .. bad .. '" in:\n' .. text) end
local function same(a, b) assert(a == b, tostring(a) .. ' is not ' .. tostring(b)) end

local function screen(over)
  local s = { version = 1, mode = 'buses', heading = 'To Holborn', subheading = 'Angel, Stop F', rows = {}, topics = {},
    buses = { { route = '73', destination = 'Oxford Circus', due_at = NOW + 250, minutes = 4 } },
    updated = '08:21', generated_at = NOW, refresh_seconds = 60 }
  for k, v in pairs(over or {}) do s[k] = v end
  return s
end
local function start(file, over, opts)
  opts = opts or {}
  opts.files = opts.files or { ['howsmycommute.txt'] = CONFIG }
  opts.now, opts.offset = opts.now or NOW, 3600
  if opts.reply == nil then opts.reply = { 200, host.encode(screen(over)) } end
  if opts.reply == false then opts.reply = nil end
  return host.start(file, opts)
end
local function cached(over, day)
  return { ['howsmycommute.txt'] = CONFIG,
    ['screen.json'] = host.encode({ screen = screen(over), day = day or (NOW + 3600) // 86400 }) }
end

test('the lock screen asks with the token, draws the answer and sleeps as told', function()
  local h = start(LOCK)
  same(h.requests[1].url, 'https://example.test/api/reader/screen')
  same(h.requests[1].headers['Authorization'], 'Bearer abc123')
  same(h.interval, 60)
  same(h.done, 1)
  local t = h.draw()
  has(t, 'To Holborn'); has(t, '73'); has(t, 'Oxford Circus'); has(t, 'min'); has(t, 'Updated 08:21')
end)

test('never sends the token over plain http, even with a packed address', function()
  package.preload['lib.site'] = function() return { url = 'http://built.test/screen', token = 'inside' } end
  local ok, h = pcall(start, LOCK, nil, { files = {} })
  package.preload['lib.site'], package.loaded['lib.site'] = nil, nil
  assert(ok, h)
  same(#h.requests, 0)
end)

test('an app downloaded from the site needs no settings file', function()
  package.preload['lib.site'] = function() return { url = 'https://built.test/screen', token = 'inside' } end
  local ok, h = pcall(start, LOCK, nil, { files = {} })
  package.preload['lib.site'], package.loaded['lib.site'] = nil, nil
  assert(ok, h)
  same(h.requests[1].url, 'https://built.test/screen')
  same(h.requests[1].headers['Authorization'], 'Bearer inside')
end)

test('minutes count down from the due time while the clock moves', function()
  local h = start(LOCK, { buses = { { route = '73', destination = 'X', due_at = NOW + 70, minutes = 1 } } })
  h.now = NOW + 30
  has(h.draw(), 'due')
  h.now = NOW + 90
  local t = h.draw()
  lacks(t, '73'); has(t, 'No buses due.')
end)

test('warnings go under the buses and stay clear of the bottom line', function()
  local bus = { route = '73', destination = 'Oxford Circus', due_at = NOW + 250, minutes = 4 }
  local closed = { label = 'Stop', text = 'This stop is closed', detail = 'Until Fri 9 Oct', style = 'alert' }
  local misses = { label = 'Buses', text = '73 and SL9 may miss this stop', detail = 'Diverted at Made Up Road', style = 'alert' }
  for _, case in ipairs({ { buses = { bus, bus, bus, bus }, rows = { misses } }, { buses = { bus, bus, bus }, rows = { closed, misses } } }) do
    for file, foot in pairs({ [LOCK] = 748, [APP] = 668 }) do
      local h = start(file, case)
      has(h.draw(), 'may miss this')
      for _, d in ipairs(h.drawn) do
        if d[1] == 'rect' and d[6] and d[6].line_width == 4 then
          assert(d[3] > 100 * #case.buses + 110 and d[3] + d[5] <= foot, file .. ': a warning from ' .. d[3] .. ' to ' .. d[3] + d[5])
        end
      end
    end
  end
end)

test('a failed try keeps recent buses, says so, and tries again soon', function()
  local h = start(LOCK, nil, { files = cached({ refresh_seconds = 1800 }), reply = false, now = NOW + 60 })
  same(h.interval, 300)
  local t = h.draw()
  has(t, 'Oxford Circus'); has(t, 'Offline')
end)

test('old buses are never shown', function()
  local h = start(LOCK, nil, { files = cached(), reply = false, now = NOW + 181 })
  local t = h.draw()
  has(t, 'No connection'); lacks(t, 'Oxford Circus')
end)

test('a screen from yesterday is never shown as today', function()
  local h = start(LOCK, nil, { files = cached({ mode = 'day', heading = 'Tomorrow' }), reply = false, now = NOW + 86400 })
  local t = h.draw()
  has(t, 'No connection'); lacks(t, 'Tomorrow')
end)

test('a wrong token is explained', function()
  local h = start(LOCK, nil, { reply = { 401, '{}' } })
  has(h.draw(), 'token is not right')
end)

test('a page that is not JSON does not replace the last screen', function()
  local h = start(LOCK, nil, { files = cached(), reply = { 200, '<html>' } })
  has(h.draw(), 'Oxford Circus')
end)

test('without a settings file nothing is sent and the screen says what to do', function()
  local h = start(LOCK, nil, { files = {} })
  same(#h.requests, 0)
  has(h.draw(), 'Download the app again')
end)

test('a plain http address is refused, so the token is never sent in the clear', function()
  local h = start(LOCK, nil, { files = { ['howsmycommute.txt'] = 'url=http://example.test\ntoken=abc' } })
  same(#h.requests, 0)
  has(h.draw(), 'https://')
end)

test('a session without Wi-Fi draws the last screen and keeps its pace', function()
  local h = start(LOCK, nil, { files = cached({ refresh_seconds = 900 }), net = false })
  same(h.interval, 900)
  has(h.draw(), 'Oxford Circus')
end)

test('the sleep stays inside what the reader accepts', function()
  same(start(LOCK, { refresh_seconds = 5 }).interval, 30)
  same(start(LOCK, { refresh_seconds = 99999 }).interval, 3600)
end)

test('the week shows dates, topics and the footer, and copes with nulls', function()
  local body = [[{"mode":"week","heading":"Week of 5 Oct","subheading":null,"buses":[],"message":null,
    "rows":[{"label":"Fri 9","text":"School finishes 13:45","detail":null,"style":"alert"},
            {"label":"Wed 7","text":"Return book pack","detail":"In the blue bag","style":"plain"}],
    "topics":[{"label":"Focus book","text":"A made-up book","detail":null}],
    "footer":"Next buses 14:30","updated":"10:00","generated_at":1791184860,"refresh_seconds":1800}]]
  local t = start(LOCK, nil, { reply = { 200, body } }).draw()
  for _, want in ipairs({ 'School finishes 13:45', 'In the blue bag', 'FOCUS BOOK', 'A made-up book', 'Next buses 14:30' }) do has(t, want) end
end)

local function pictures(h)
  local n = 0
  for _, d in ipairs(h.drawn) do if d[1] == 'image' then n = n + 1; same(d[2].bytes, 'bytes of UE5H') end end
  return n
end
local WEEK = { mode = 'week', heading = 'Week of 5 October', buses = {}, footer = 'Next buses 14:30', image = 'UE5H' }

test('a picture from the site takes the place of the text, above the footer', function()
  local h = start(LOCK, WEEK)
  local t = h.draw(); h.draw()
  same(pictures(h), 1); same(h.decoded, 1)
  has(t, 'Next buses 14:30'); has(t, 'Updated 08:21'); lacks(t, 'Week of')
end)

test('a picture that cannot be shown falls back to text', function()
  local h = start(LOCK, WEEK, { bad_image = true })
  has(h.draw(), 'Week of 5 October'); same(pictures(h), 0)
end)

test('offline is said below the picture, and in text in the app', function()
  local h = start(LOCK, nil, { files = cached(WEEK), reply = false })
  has(h.draw(), 'Offline'); same(pictures(h), 1)
  h = start(APP, nil, { files = cached(WEEK), reply = false })
  has(h.draw(), 'Offline'); same(pictures(h), 0)
end)

test('larger buses are a picture only while the minutes are fresh', function()
  local larger = { image = 'UE5H', text_size = 'large' }
  local h = start(LOCK, larger)
  same(h.requests[1].headers['X-Reader-Pictures'], 'buses')
  lacks(h.draw(), 'Oxford Circus'); same(pictures(h), 1)
  h.now = NOW + 91
  has(h.draw(), 'Oxford Circus'); same(pictures(h), 0)
  h = start(LOCK, nil, { files = cached(larger), reply = false, now = NOW + 30 })
  has(h.draw(), 'Oxford Circus'); has(h.text, 'Offline'); same(pictures(h), 0)
end)

test('the bottom line is larger with larger text, when it fits', function()
  local function foot(over)
    local h = start(LOCK, over); h.draw()
    return h.drawn[#h.drawn][5].font.name
  end
  same(foot({ footer = 'Buses 14:30' }), 'small')
  same(foot({ footer = 'Buses 14:30', text_size = 'largest' }), 'medium')
  same(foot({ footer = 'Old times, TfL is not answering', text_size = 'largest' }), 'small')
end)

test('an old picture is not shown on another day', function()
  local h = start(LOCK, nil, { files = cached(WEEK), reply = false, now = NOW + 86400 })
  has(h.draw(), 'No connection'); same(pictures(h), 0)
end)

test('nothing is drawn off the screen, however long the text', function()
  local rows, topics = {}, {}
  for i = 1, 12 do rows[i] = { label = 'Wed 7', text = ('long words here '):rep(12), detail = ('more '):rep(40), style = 'alert' } end
  for i = 1, 3 do topics[i] = { label = 'Maths', text = ('counting '):rep(20), detail = ('again '):rep(40) } end
  local h = start(LOCK, { mode = 'week', buses = {}, rows = rows, topics = topics })
  h.draw()
  for _, d in ipairs(h.drawn) do
    if d[1] == 'text' then assert(d[3] <= 780 and d[2] >= 0 and d[2] <= 480, d[4]) end
  end
end)

test('the app refreshes and turns the lock screen on and off', function()
  local h = start(APP)
  has(h.draw(), 'Use as')
  on_input(h.ctx, { type = 'pointer', phase = 'up', x = 400, y = 750 })
  same(h.default, true); has(h.draw(), 'screen: on')
  on_input(h.ctx, { type = 'pointer', phase = 'up', x = 150, y = 750 })
  same(#h.requests, 2)
end)

test('a second refresh waits for the first', function()
  local h = start(APP, nil, { wait = true })
  has(h.draw(), 'Loading')
  on_input(h.ctx, { type = 'pointer', phase = 'up', x = 150, y = 750 })
  same(#h.requests, 1)
  h.answer(); has(h.draw(), 'Refresh')
end)

-- A site with a school day either side of today, Monday the 5th.
local function days(opts)
  opts = opts or {}
  local around = { ['2026-10-02'] = { nil, '2026-10-05' }, ['2026-10-05'] = { '2026-10-02', '2026-10-06' }, ['2026-10-06'] = { '2026-10-05', nil } }
  opts.reply = function(spec)
    if opts.down then return nil end
    local day = spec.url:match('day=([%d-]+)')
    local s = screen(day and { mode = 'day', heading = 'Page ' .. day, buses = {} })
    s.day = day or '2026-10-05'
    s.previous, s.next = around[s.day][1], around[s.day][2]
    return { 200, host.encode(s) }
  end
  return start(APP, nil, opts), opts
end
local ms = 0
local function key(h, k, phase)
  ms = ms + 1000
  return on_input(h.ctx, { type = 'key', key = k, phase = phase or 'down', time_ms = ms })
end

test('the side buttons turn to the next and previous day, and stop at the ends', function()
  local h = days()
  key(h, 'down'); has(h.draw(), 'Page 2026-10-06'); has(h.text, 'Today')
  same(h.requests[2].url, 'https://example.test/api/reader/screen?day=2026-10-06')
  key(h, 'down'); same(#h.requests, 2)
  key(h, 'up'); has(h.draw(), 'Oxford Circus'); same(#h.requests, 2)
  key(h, 'left'); has(h.draw(), 'Page 2026-10-02')
  key(h, 'right'); key(h, 'right'); has(h.draw(), 'Page 2026-10-06')
  same(#h.requests, 3)
end)

test('coming back to today after a while asks for it again', function()
  local h = days()
  key(h, 'down'); h.now = NOW + 90
  key(h, 'up'); same(#h.requests, 3); same(h.requests[3].url, 'https://example.test/api/reader/screen')
end)

test('one press of a side button counts once, with its release and repeats', function()
  local h = days()
  ms = ms + 1000
  for _, e in ipairs({ { 'down', 0 }, { 'down', 100 }, { 'up', 150 } }) do
    on_input(h.ctx, { type = 'key', key = 'up', phase = e[1], time_ms = ms + e[2] })
  end
  has(h.draw(), 'Page 2026-10-02'); same(#h.requests, 2)
end)

test('a swipe and the buttons on the screen turn the day too', function()
  local h = days()
  on_input(h.ctx, { type = 'pointer', phase = 'up', gesture = 'swipe_left', x = 100, y = 300 })
  has(h.draw(), 'Page 2026-10-06')
  on_input(h.ctx, { type = 'pointer', phase = 'up', x = 50, y = 750 }); has(h.draw(), 'Oxford Circus')
  on_input(h.ctx, { type = 'pointer', phase = 'up', x = 260, y = 750 }); has(h.draw(), 'Page 2026-10-06')
end)

test('another day is never kept for the lock screen', function()
  local h = days()
  key(h, 'down'); h.draw()
  lacks(h.files['screen.json'], 'Page')
end)

test('Today, Back and two quiet minutes return to the live screen', function()
  local h = days()
  key(h, 'down')
  on_input(h.ctx, { type = 'pointer', phase = 'up', x = 150, y = 750 }); has(h.draw(), 'Oxford Circus')
  key(h, 'down'); same(key(h, 'back', 'up'), true); has(h.draw(), 'Oxford Circus')
  same(key(h, 'back', 'up'), false)
  key(h, 'down'); key(h, 'up'); key(h, 'down')
  local timers = h.timers
  timers[#timers - 1].fn(); has(h.draw(), 'Page 2026-10-06')
  timers[#timers].fn(); has(h.draw(), 'Oxford Circus')
end)

test('a day that cannot be fetched says so and can be tried again', function()
  local h, site = days()
  site.down = true
  key(h, 'down'); has(h.draw(), 'No connection')
  site.down = false
  key(h, 'down'); has(h.draw(), 'Page 2026-10-06')
end)

test('Today while a day is loading is not undone when the day arrives', function()
  local h, site = days()
  local ask = h.ctx.net.request
  local late
  h.ctx.net.request = function(self, spec, fn) late = function() ask(self, spec, fn) end; return {} end
  key(h, 'down'); has(h.draw(), 'Loading')
  local day = late
  key(h, 'back', 'up'); day()
  has(h.draw(), 'Oxford Circus')
end)

print(string.format('%d tests, %d failed', count, failed))
os.exit(failed == 0)
