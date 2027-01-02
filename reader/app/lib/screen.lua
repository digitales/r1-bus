-- Shared by the app and the lock screen: reads the settings file, asks the site what to
-- show, keeps the last answer and draws it. The site decides everything; this only draws.
local M = {}

local CONFIG, CACHE = 'howsmycommute.txt', 'screen.json'
local W, H, X = 480, 800, 24
local BUS_MAX_AGE = 180      -- old bus times are worse than none
local BUS_PICTURE_AGE = 90   -- a picture cannot count its minutes down
local RETRY = 300            -- seconds until the next try after a failed one

local function read(ctx, name)
  local ok, s = pcall(function() return ctx.storage:read(name) end)
  return ok and type(s) == 'string' and s or nil
end

local function str(v) return type(v) == 'string' and v ~= '' and v or nil end
local function list(v) return type(v) == 'table' and v or {} end

local function decode(ctx, s)
  local ok, d = pcall(function() return ctx.json:decode(s) end)
  return ok and type(d) == 'table' and d or nil
end

local function clock(ctx)
  local ok, t = pcall(function() return ctx.clock:now() end)
  if not ok or type(t) ~= 'table' then return nil end
  return tonumber(t.epoch_sec), tonumber(t.local_sec)
end

-- the token goes with every request, so never over plain http
local function secure(site)
  if site.url:sub(1, 8) ~= 'https://' then return nil, 'The url must start with https://' end
  return site
end

-- url and token, or nil and what is wrong. An app downloaded from the site carries them.
function M.config(ctx)
  local ok, site = pcall(require, 'lib.site')
  if ok and type(site) == 'table' and str(site.url) and str(site.token) then return secure(site) end
  local s = read(ctx, CONFIG)
  if not s then return nil, 'Download the app again from the reader page on your site.' end
  local url = s:match('url%s*=%s*(%S+)')
  local token = s:match('token%s*=%s*(%S+)')
  if not url or not token then return nil, 'howsmycommute.txt needs a url line and a token line.' end
  return secure({ url = url, token = token })
end

-- the last answer: { screen =, day = } (day: the reader's local date it arrived on)
function M.cached(ctx)
  local s = read(ctx, CACHE)
  local d = s and decode(ctx, s)
  return d and type(d.screen) == 'table' and d or nil
end

-- asks the site; done(err) runs once, with nil when a new answer was saved.
-- With a day (YYYY-MM-DD) it asks for that one, and hands it to done(nil, screen) instead of
-- saving it, so the lock screen never shows it. Returns true when the request was sent.
function M.fetch(ctx, config, done, day)
  local ok, job = pcall(function()
    return ctx.net:request({
      url = config.url .. (day and (config.url:find('?', 1, true) and '&' or '?') .. 'day=' .. day or ''),
      method = 'GET',
      headers = { ['Authorization'] = 'Bearer ' .. config.token, ['Accept'] = 'application/json',
        ['X-Reader-Pictures'] = 'buses' },
      timeout_ms = 20000,
    }, function(_, resp)
      local status = type(resp) == 'table' and (tonumber(resp.status) or tonumber(resp.code)) or nil
      if status == 401 then return done('The token is not right. Copy it from the site again.') end
      if type(resp) ~= 'table' or resp.ok == false or type(resp.body) ~= 'string' or (status and status >= 300) then
        return done(status and ('The site answered ' .. status .. '.') or 'No connection.')
      end
      local screen = decode(ctx, resp.body)
      if not screen or not str(screen.mode) then return done('The site sent something unexpected.') end
      if day then return done(nil, screen) end
      local _, here = clock(ctx)
      local saved = pcall(function()
        ctx.storage:write(CACHE, ctx.json:encode({ screen = screen, day = here and here // 86400 or -1 }))
      end)
      done(not saved and 'Could not save.' or nil)
    end)
  end)
  return ok and job ~= nil and job ~= false
end

-- a screen held in memory, in the shape of M.cached
function M.page(ctx, screen)
  local _, here = clock(ctx)
  return { screen = screen, day = here and here // 86400 or -1 }
end

-- seconds since the site made this screen
function M.age(ctx, screen)
  local now = clock(ctx)
  return now and now - (tonumber(screen.generated_at) or 0) or 0
end

-- the day before or after ('previous' or 'next') the one on screen, if the site gave one
function M.neighbour(screen, way) return screen and str(screen[way]) end

-- seconds until the next wake
function M.interval(cache, failed)
  local s = cache and tonumber(cache.screen.refresh_seconds) or RETRY
  if failed then s = math.min(s, RETRY) end
  return math.floor(math.max(30, math.min(3600, s)))
end

------------------------------------------------------------------ drawing

local function width(f, s)
  local ok, w = pcall(function() return f:measure(s) end)
  return ok and tonumber(w) or #s * 12
end

local function wrap(f, s, room, most)
  local lines, line, cut = {}, '', false
  for word in s:gmatch('%S+') do
    local try = line == '' and word or line .. ' ' .. word
    if line == '' or width(f, try) <= room then
      line = try
    elseif #lines + 1 == most then
      cut = true
      break
    else
      lines[#lines + 1] = line
      line = word
    end
  end
  if cut then line = line .. '...' end
  if line ~= '' then lines[#lines + 1] = line end
  return lines
end

-- writes wrapped text and returns the y below it
local function para(g, f, x, y, s, room, most, bold)
  for _, l in ipairs(wrap(f, s, room, most)) do
    g:text(x, y, l, { font = f, bold = bold })
    y = y + (tonumber(f.line_height) or 24) + 4
  end
  return y
end

-- The built-in fonts stop at 30 pixels, so the minutes are drawn as seven-segment digits.
local SEGMENTS = {
  ['0'] = 'abcdef', ['1'] = 'bc', ['2'] = 'abged', ['3'] = 'abgcd', ['4'] = 'fgbc',
  ['5'] = 'afgcd', ['6'] = 'afgedc', ['7'] = 'abc', ['8'] = 'abcdefg', ['9'] = 'abcdfg',
}
local DW, DH, DT, DGAP = 30, 56, 8, 10

local function digit(g, x, y, d)
  local half = DH // 2
  local at = {
    a = { 0, 0, DW, DT }, g = { 0, half - DT // 2, DW, DT }, d = { 0, DH - DT, DW, DT },
    f = { 0, 0, DT, half }, b = { DW - DT, 0, DT, half },
    e = { 0, half, DT, DH - half }, c = { DW - DT, half, DT, DH - half },
  }
  for s in (SEGMENTS[d] or ''):gmatch('.') do
    local r = at[s]
    g:rect(x + r[1], y + r[2], r[3], r[4], { fill = true })
  end
end

local function number_right(g, right, y, n)
  local s = tostring(n)
  local x = right - #s * DW - (#s - 1) * DGAP
  for d in s:gmatch('.') do
    digit(g, x, y, d)
    x = x + DW + DGAP
  end
end

local function rule(g, y) g:rect(X, y, W - 2 * X, 2, { fill = true }) end

local function draw_buses(g, F, screen, now, y)
  local shown = 0
  for _, bus in ipairs(list(screen.buses)) do
    local minutes = tonumber(bus.minutes) or 0
    if now and tonumber(bus.due_at) then minutes = (tonumber(bus.due_at) - now) // 60 end
    if minutes >= 0 and minutes < 100 then
      rule(g, y)
      local route = str(bus.route) or '?'
      local bw = math.max(84, width(F.large, route) + 28)
      g:rect(X, y + 24, bw, 52, { line_width = 3, radius = 8 })
      g:text(X + bw // 2, y + 50, route, { font = F.large, align = 'center', valign = 'middle', bold = true })
      local dx = X + bw + 16
      local lines = wrap(F.medium, str(bus.destination) or '', 340 - dx, 2)
      local lh = (tonumber(F.medium.line_height) or 24) + 2
      for i, l in ipairs(lines) do
        g:text(dx, y + 50 - #lines * lh // 2 + (i - 1) * lh, l, { font = F.medium })
      end
      if minutes == 0 then
        g:text(W - X, y + 50, 'due', { font = F.large, align = 'right', valign = 'middle', bold = true })
      else
        number_right(g, W - X - 48, y + 22, minutes)
        g:text(W - X, y + 78, 'min', { font = F.small, align = 'right', valign = 'bottom' })
      end
      y = y + 100
      shown = shown + 1
    end
  end
  if shown > 0 then rule(g, y) end
  return y + 20, shown
end

local function draw_rows(g, F, rows, y, bottom)
  for _, row in ipairs(rows) do
    if y > bottom - 40 then break end
    local alert, bold = row.style == 'alert', row.style ~= 'plain'
    local top = y
    if alert then y = y + 10 end
    g:text(X + 10, y, str(row.label) or '', { font = F.medium, bold = true })
    y = para(g, F.medium, X + 100, y, str(row.text) or '', W - 2 * X - 110, 2, bold)
    if str(row.detail) then y = para(g, F.small, X + 100, y, row.detail, W - 2 * X - 110, 2) end
    if alert then
      g:rect(X, top, W - 2 * X, y + 4 - top, { line_width = 4, radius = 8 })
      y = y + 8
    end
    y = y + 8
  end
  return y
end

local function draw_topics(g, F, topics, y, bottom)
  for _, topic in ipairs(topics) do
    if y > bottom - 80 then break end
    rule(g, y)
    g:text(X, y + 10, (str(topic.label) or ''):upper(), { font = F.small, bold = true })
    y = para(g, F.large, X, y + 34, str(topic.text) or '', W - 2 * X, 2, true)
    if str(topic.detail) then y = para(g, F.medium, X, y, topic.detail, W - 2 * X, 2) end
    y = y + 8
  end
  return y
end

-- The site sends the school screens as a picture, because text here is black only and stops at
-- 30 pixels. Buses come as one too when larger text is chosen there. Returns false when it cannot be shown, and the text layout is drawn instead.
local shown, shown_from

local function draw_picture(ctx, g, data)
  if data ~= shown_from then
    if shown then pcall(function() shown:release() end) end
    shown, shown_from = nil, data
    local ok, image = pcall(function() return ctx.image:decode(ctx.base64:decode(data), { max_w = W, max_h = H }) end)
    shown = ok and image or nil
  end
  if not shown then return false end
  local ok, drawn, why = pcall(function() return g:image(shown, 0, 0) end)
  return ok and not (drawn == nil and why ~= nil)
end

local function draw_footer(g, F, screen, problem, foot)
  rule(g, foot)
  local left, right = problem and 'Offline, trying again' or str(screen.footer) or '', 'Updated ' .. (str(screen.updated) or '')
  local larger = str(screen.text_size) and screen.text_size ~= 'standard'
  local f = larger and width(F.medium, left) + width(F.medium, right) + 16 <= W - 2 * X and F.medium or F.small
  g:text(X, foot + 14, left, { font = f })
  g:text(W - X, foot + 14, right, { font = f, align = 'right' })
end

-- a notice that fills the screen
function M.notice(ctx, g, title, text)
  local F = ctx.fonts
  g:clear(0)
  g:text(X, 28, title, { font = F.large, bold = true })
  rule(g, 76)
  para(g, F.medium, X, 96, text, W - 2 * X, 8)
end

-- draws the last answer. problem: why the latest try failed, if it did
function M.draw(ctx, g, cache, problem, bottom)
  bottom = bottom or H
  local F = ctx.fonts
  if not cache then
    return M.notice(ctx, g, 'Commute', problem or 'Waiting for the first update.')
  end

  local screen = cache.screen
  local now, here = clock(ctx)
  local age = now and now - (tonumber(screen.generated_at) or 0) or 0
  local other_day = here and tonumber(cache.day) ~= here // 86400
  if screen.mode == 'buses' and age > BUS_MAX_AGE or other_day then
    return M.notice(ctx, g, 'No connection', 'Last update ' .. (str(screen.updated) or 'unknown') ..
      (other_day and ' on an earlier day. ' or '. ') .. (problem or 'The reader keeps trying.'))
  end

  g:clear(0)
  -- In the app the buttons take the footer's place, so a failed refresh is only told in text.
  local in_app = bottom < H
  -- Without a fresh answer the buses are drawn here instead, where the minutes count down.
  local stale_buses = screen.mode == 'buses' and (problem or age > BUS_PICTURE_AGE)
  if str(screen.image) and not (in_app and problem) and not stale_buses and draw_picture(ctx, g, screen.image) then
    if not in_app then draw_footer(g, F, screen, problem, bottom - 52) end
    return
  end
  g:text(X, 28, str(screen.heading) or '', { font = F.large, bold = true })
  if str(screen.subheading) then g:text(X, 68, screen.subheading, { font = F.medium }) end
  local y, foot = 110, bottom - 52

  local shown = 0
  if screen.mode == 'buses' then y, shown = draw_buses(g, F, screen, now, y) end
  local rows, topics = list(screen.rows), list(screen.topics)
  if #rows > 0 then
    rule(g, y)
    y = draw_rows(g, F, rows, y + 14, foot)
  end
  y = draw_topics(g, F, topics, y, foot)
  local message = str(screen.message)
  if screen.mode == 'buses' and shown == 0 and not message then message = 'No buses due.' end
  if message then
    rule(g, y)
    para(g, F.medium, X, y + 16, message, W - 2 * X, 4)
  end

  draw_footer(g, F, screen, problem, foot)
end

return M
