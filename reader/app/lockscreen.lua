-- One short session each time the reader wakes while locked: ask the site, draw, sleep for as
-- long as the site said.
local S = require('lib.screen')
local cache, problem

local function sleep_for(ctx, failed)
  pcall(function() ctx.lock:set_interval(S.interval(cache, failed)) end)
end

local function finish(ctx) pcall(function() ctx.lock:done() end) end

function on_load(ctx)
  cache = S.cached(ctx)
  local config, wrong = S.config(ctx)
  if not config then
    cache, problem = nil, wrong
    return sleep_for(ctx, true)
  end
  sleep_for(ctx, true)
  if not ctx.net then return sleep_for(ctx, false) end
  local sent = S.fetch(ctx, config, function(err)
    problem = err
    cache = S.cached(ctx) or cache
    sleep_for(ctx, err ~= nil)
    finish(ctx)
  end)
  if not sent then problem = 'No connection.' end
end

function on_draw(ctx, g)
  if not g then return end
  local ok, err = pcall(S.draw, ctx, g, cache, problem)
  if not ok then g:text(24, 760, 'Error: ' .. tostring(err):sub(1, 60)) end
end
