-- The app itself: shows the same screen as the lock screen, turns to other days, and has the
-- button that makes it the lock screen. The lock screen gets no key presses from the firmware,
-- so turning days only works in here.
local S = require('lib.screen')
local BAR = 720
local KEY_GAP = 250           -- a press arrives as several events
local LIVE_AGAIN = 120000     -- milliseconds without a press before the live screen returns

local cache, problem, busy
local page, pages = nil, {}   -- the other day on screen, and those already fetched
local wanted, failed          -- the day being fetched, and why the last one could not be
local last_key, last_ms
local presses = 0

local function refresh(ctx)
  local config, wrong = S.config(ctx)
  if not config then
    cache, problem = nil, wrong
    return
  end
  if busy then return end
  busy = true
  local sent = S.fetch(ctx, config, function(err)
    busy, problem = false, err
    cache = S.cached(ctx) or cache
    ctx:invalidate()
  end)
  if not sent then busy, problem = false, 'No connection.' end
end

local function elsewhere() return page ~= nil or wanted ~= nil or failed ~= nil end

local function live(ctx)
  page, pages, wanted, failed = nil, {}, nil, nil
  refresh(ctx)
end

local function turn(ctx, way)
  if wanted then return end
  local day = S.neighbour((page or cache or {}).screen, way)
  if not day then return end
  failed = nil
  if cache and day == cache.screen.day then
    page = nil
    if S.age(ctx, cache.screen) > 60 then refresh(ctx) end
    return
  end
  if pages[day] then page = pages[day] return end
  local config = S.config(ctx)
  if not config then return end
  wanted = day
  local sent = S.fetch(ctx, config, function(err, screen)
    if wanted ~= day then return end
    wanted, failed = nil, err
    if screen then
      pages[day] = S.page(ctx, screen)
      page = pages[day]
    end
    ctx:invalidate()
  end, day)
  if not sent then wanted, failed = nil, 'No connection.' end
end

-- Someone who wanders off should find today's buses, not the day they left it on.
local function return_later(ctx)
  presses = presses + 1
  local mine = presses
  pcall(function()
    ctx:after(LIVE_AGAIN, function()
      if mine == presses and elsewhere() then
        live(ctx)
        ctx:invalidate()
      end
    end)
  end)
end

local function is_lock(ctx)
  local ok, on = pcall(function() return ctx.lockscreen:is_default() end)
  return ok and on == true
end

local function toggle_lock(ctx)
  if is_lock(ctx) then
    pcall(function() ctx.lockscreen:clear_default() end)
  else
    pcall(function() ctx.lockscreen:set_default() end)
  end
end

local BUTTONS = {
  { x = 16, w = 84, label = function() return 'Back' end, press = function(ctx) turn(ctx, 'previous') end, way = 'previous' },
  { x = 108, w = 108, label = function() return (busy or wanted) and 'Loading' or elsewhere() and 'Today' or 'Refresh' end, press = live },
  { x = 224, w = 84, label = function() return 'Next' end, press = function(ctx) turn(ctx, 'next') end, way = 'next' },
  { x = 316, w = 148, label = function(ctx) return is_lock(ctx) and 'Lock' or 'Use as', is_lock(ctx) and 'screen: on' or 'lock screen' end, press = toggle_lock },
}

function on_load(ctx)
  cache = S.cached(ctx)
  refresh(ctx)
end

function on_draw(ctx, g)
  if not g then return end
  local ok, err = pcall(function()
    if failed then
      S.notice(ctx, g, 'No connection', failed .. ' Press the button again to retry, or Today to go back.')
    else
      S.draw(ctx, g, page or cache, not page and problem or nil, BAR)
    end
  end)
  if not ok then g:text(24, 680, 'Error: ' .. tostring(err):sub(1, 60)) end
  for _, b in ipairs(BUTTONS) do
    -- no frame: there is no day that way
    if not b.way or S.neighbour((page or cache or {}).screen, b.way) then
      local one, two = b.label(ctx)
      local middle = b.x + b.w // 2
      g:rect(b.x, BAR + 8, b.w, 60, { line_width = 2, radius = 8 })
      if two then
        g:text(middle, BAR + 27, one, { font = ctx.fonts.small, align = 'center', valign = 'middle' })
        g:text(middle, BAR + 49, two, { font = ctx.fonts.small, align = 'center', valign = 'middle' })
      else
        g:text(middle, BAR + 38, one, { font = ctx.fonts.medium, align = 'center', valign = 'middle' })
      end
    end
  end
end

local function released(event) return event.phase == 'up' or event.phase == 'release' or event.phase == 'released' end

-- true for the first event of a press only
local function pressed(event)
  if released(event) then return false end
  local now = tonumber(event.time_ms)
  local again = now and last_ms and event.key == last_key and now - last_ms >= 0 and now - last_ms < KEY_GAP
  last_key, last_ms = event.key, now
  return not again
end

function on_input(ctx, event)
  if event.type == 'key' then
    if event.key == 'back' then
      if not elsewhere() then return false end
      if event.phase == nil or released(event) then live(ctx) end
    elseif event.key == 'down' or event.key == 'right' then
      if pressed(event) then turn(ctx, 'next') end
    elseif event.key == 'up' or event.key == 'left' then
      if pressed(event) then turn(ctx, 'previous') end
    else
      return false
    end
  elseif event.type == 'pointer' and event.phase == 'up' then
    if event.gesture == 'swipe_left' then
      turn(ctx, 'next')
    elseif event.gesture == 'swipe_right' then
      turn(ctx, 'previous')
    elseif (event.y or 0) >= BAR then
      for _, b in ipairs(BUTTONS) do
        if event.x >= b.x and event.x < b.x + b.w then b.press(ctx) end
      end
    else
      return false
    end
  else
    return false
  end
  return_later(ctx)
  ctx:invalidate()
  return true
end
