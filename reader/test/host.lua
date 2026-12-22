-- A stand-in for the reader: just enough of its Lua API to run the app and record what it draws.
-- It checks the app's logic, not the firmware's behaviour.
local M = {}

-- a small JSON reader and writer; the real host has ctx.json
local function encode(v)
  if type(v) == 'table' then
    local out = {}
    if #v > 0 or next(v) == nil then
      for _, x in ipairs(v) do out[#out + 1] = encode(x) end
      return '[' .. table.concat(out, ',') .. ']'
    end
    for k, x in pairs(v) do out[#out + 1] = encode(tostring(k)) .. ':' .. encode(x) end
    table.sort(out)
    return '{' .. table.concat(out, ',') .. '}'
  elseif type(v) == 'string' then
    return '"' .. v:gsub('[%c"\\]', function(c) return string.format('\\u%04x', c:byte()) end) .. '"'
  elseif type(v) == 'number' or type(v) == 'boolean' then
    return tostring(v)
  end
  return 'null'
end

-- the host's null is neither nil nor a string or table; a function stands in for it
local null
null = function() return null end

local function decode(s)
  local pos = 1
  local value
  local function skip() pos = s:find('%S', pos) or #s + 1 end
  local function text()
    local out = {}
    pos = pos + 1
    while true do
      local c = s:sub(pos, pos)
      if c == '"' then pos = pos + 1; return table.concat(out) end
      if c == '' then error('unfinished string') end
      if c == '\\' then
        local e = s:sub(pos + 1, pos + 1)
        if e == 'u' then
          out[#out + 1] = utf8.char(tonumber(s:sub(pos + 2, pos + 5), 16)); pos = pos + 6
        else
          out[#out + 1] = ({ n = '\n', t = '\t', r = '\r', b = '\b', f = '\f' })[e] or e; pos = pos + 2
        end
      else out[#out + 1] = c; pos = pos + 1 end
    end
  end
  function value()
    skip()
    local c = s:sub(pos, pos)
    if c == '{' or c == '[' then
      local out, stop = {}, c == '{' and '}' or ']'
      pos = pos + 1; skip()
      if s:sub(pos, pos) == stop then pos = pos + 1; return out end
      while true do
        skip()
        if c == '{' then
          local k = text(); skip()
          assert(s:sub(pos, pos) == ':', 'expected :'); pos = pos + 1
          out[k] = value()
        else out[#out + 1] = value() end
        skip()
        local n = s:sub(pos, pos); pos = pos + 1
        if n == stop then return out end
        assert(n == ',', 'expected ,')
      end
    elseif c == '"' then return text() end
    for word, v in pairs({ ['true'] = true, ['false'] = false }) do
      if s:sub(pos, pos + #word - 1) == word then pos = pos + #word; return v end
    end
    if s:sub(pos, pos + 3) == 'null' then pos = pos + 4; return null end
    local n = assert(s:match('^-?[%d.eE+-]+', pos), 'bad JSON'); pos = pos + #n
    return math.tointeger(tonumber(n)) or tonumber(n)
  end
  local v = value(); skip()
  assert(pos > #s, 'trailing text')
  return v
end
M.encode, M.decode = encode, decode

-- opts: files = {name = text}, now = epoch, offset = seconds east of UTC, net = false for none,
--       reply = {status, body} or nil for no answer
function M.new(opts)
  local host = { files = opts.files or {}, requests = {}, timers = {}, drawn = {}, done = 0, now = opts.now, reply = opts.reply }
  local function font(size, name)
    return { line_height = size, name = name, measure = function(_, s) return utf8.len(s) * size * 13 // 24 end }
  end
  local ctx = {
    fonts = { small = font(20, 'small'), medium = font(24, 'medium'), large = font(30, 'large') },
    json = { encode = function(_, v) return encode(v) end, decode = function(_, s) return decode(s) end },
    clock = { now = function() return { epoch_sec = host.now, local_sec = host.now + (opts.offset or 0) } end },
    storage = {
      read = function(_, n) return host.files[n], host.files[n] and nil or 'not_found' end,
      write = function(_, n, s) host.files[n] = s; return true end,
    },
    lock = { set_interval = function(_, n) host.interval = n; return true end, done = function() host.done = host.done + 1 end },
    lockscreen = {
      is_default = function() return host.default == true end,
      set_default = function() host.default = true end,
      clear_default = function() host.default = false end,
    },
    base64 = { decode = function(_, s) return 'bytes of ' .. s end },
    image = { decode = function(_, bytes)
      host.decoded = (host.decoded or 0) + 1
      if opts.bad_image then return nil, 'decode_failed' end
      return { bytes = bytes, release = function() end }
    end },
    after = function(_, ms, fn) host.timers[#host.timers + 1] = { ms = ms, fn = fn } end,
    invalidate = function() host.invalidated = true end,
  }
  if opts.net ~= false then
    ctx.net = { request = function(_, spec, fn)
      host.requests[#host.requests + 1] = spec
      local r = host.reply
      if type(r) == 'function' then r = r(spec) end
      host.answer = function() fn(ctx, r and { status = r[1], ok = true, body = r[2] } or { ok = false, err = 'no_network' }) end
      if not opts.wait then host.answer() end
      return {}
    end }
  end
  host.ctx = ctx
  local g = {}
  for _, name in ipairs({ 'clear', 'rect', 'text', 'line', 'circle', 'image' }) do
    g[name] = function(_, ...) host.drawn[#host.drawn + 1] = { name, ... } end
  end
  function host.draw()
    host.drawn = {}
    on_draw(ctx, g)
    local words = {}
    for _, d in ipairs(host.drawn) do if d[1] == 'text' then words[#words + 1] = d[4] end end
    host.text = table.concat(words, '\n')
    return host.text
  end
  return host
end

function M.start(file, opts)
  package.loaded['lib.screen'] = nil
  on_load, on_draw, on_input = nil, nil, nil
  local host = M.new(opts)
  dofile(file)
  on_load(host.ctx)
  return host
end

return M
