-- The app itself: shows the same screen, with buttons to refresh it and make it the lock screen.
local S = require('lib.screen')
local BAR = 720
local cache, problem, busy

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

local function is_lock(ctx)
  local ok, on = pcall(function() return ctx.lockscreen:is_default() end)
  return ok and on == true
end

function on_load(ctx)
  cache = S.cached(ctx)
  refresh(ctx)
end

function on_draw(ctx, g)
  if not g then return end
  local ok, err = pcall(S.draw, ctx, g, cache, problem, BAR)
  if not ok then g:text(24, 680, 'Error: ' .. tostring(err):sub(1, 60)) end
  local labels = { busy and 'Updating' or 'Refresh', is_lock(ctx) and 'Lock screen: on' or 'Use as lock screen' }
  for i, label in ipairs(labels) do
    local x = i == 1 and 24 or 184
    local w = i == 1 and 144 or 272
    g:rect(x, BAR + 8, w, 56, { line_width = 2, radius = 8 })
    g:text(x + w // 2, BAR + 36, label, { font = ctx.fonts.medium, align = 'center', valign = 'middle' })
  end
end

function on_input(ctx, event)
  if event.type ~= 'pointer' or event.phase ~= 'up' or (event.y or 0) < BAR then return false end
  if event.x < 176 then
    refresh(ctx)
  elseif is_lock(ctx) then
    pcall(function() ctx.lockscreen:clear_default() end)
  else
    pcall(function() ctx.lockscreen:set_default() end)
  end
  ctx:invalidate()
  return true
end
