export interface AudioTags {
  artist?: string
  title?: string
}

const utf8 = new TextDecoder('utf-8', { fatal: true })
const latin1 = new TextDecoder('iso-8859-1')
const MAX_TAG_BYTES = 16 * 1024 * 1024
const MAX_TEXT_BYTES = 64 * 1024
const MAX_CONTAINER_CHUNKS = 10_000

async function read(file: Blob, start: number, length: number): Promise<DataView> {
  return new DataView(await file.slice(start, start + length).arrayBuffer())
}

function bytes(data: DataView, start: number, end = data.byteLength): Uint8Array {
  return new Uint8Array(data.buffer, data.byteOffset + start, end - start)
}

function code(data: DataView, start: number, length = 4): string {
  return String.fromCharCode(...bytes(data, start, start + length))
}

function text(value: Uint8Array, decoder = utf8): string {
  // Some older tags use a single-byte encoding without declaring it.
  try {
    return decoder.decode(value).replace(/\0.*$/s, '').trim()
  } catch {
    return latin1.decode(value).replace(/\0.*$/s, '').trim()
  }
}

function record(tags: AudioTags, field: keyof AudioTags | undefined, value: string): void {
  if (field && value && !tags[field]) tags[field] = value
}

function syncSafeNumber(data: DataView, start: number): number {
  const [a, b, c, d] = bytes(data, start, start + 4)
  return ((a & 127) << 21) | ((b & 127) << 14) | ((c & 127) << 7) | (d & 127)
}

function undoUnsynchronization(value: Uint8Array): Uint8Array {
  const result = new Uint8Array(value.length)
  let written = 0
  for (let index = 0; index < value.length; index += 1) {
    result[written++] = value[index]
    if (value[index] === 255 && value[index + 1] === 0) index += 1
  }
  return result.subarray(0, written)
}

function id3Text(value: Uint8Array): string {
  const encoding = value[0]
  const content = value.subarray(1)
  if (encoding === 0) return text(content, latin1)
  if (encoding === 3) return text(content)
  if (encoding === 1 || encoding === 2) {
    const littleEndian = encoding === 1 && content[0] === 255 && content[1] === 254
    return text(content, new TextDecoder(littleEndian ? 'utf-16le' : 'utf-16be'))
  }
  return ''
}

async function readId3(file: Blob, start: number, end: number, tags: AudioTags): Promise<void> {
  const header = await read(file, start, Math.min(10, end - start))
  if (header.byteLength < 10 || code(header, 0, 3) !== 'ID3') return
  const version = header.getUint8(3)
  if (version < 2 || version > 4) return
  const flags = header.getUint8(5)
  const bodyLength = syncSafeNumber(header, 6)
  if (bodyLength > MAX_TAG_BYTES || start + 10 + bodyLength > end || (version === 2 && flags & 0x40)) return

  let body = await read(file, start + 10, bodyLength)
  if (version < 4 && flags & 0x80) {
    const restored = undoUnsynchronization(bytes(body, 0))
    body = new DataView(restored.buffer, restored.byteOffset, restored.byteLength)
  }
  const hasExtendedHeader = version >= 3 && (flags & 0x40) !== 0
  if (hasExtendedHeader && body.byteLength < 4) return
  let offset = hasExtendedHeader ? (version === 4 ? syncSafeNumber(body, 0) : 4 + body.getUint32(0)) : 0
  const headerLength = version === 2 ? 6 : 10
  while (offset + headerLength <= body.byteLength && !(tags.artist && tags.title)) {
    const id = code(body, offset, version === 2 ? 3 : 4)
    if (!/^[A-Z0-9]{3,4}$/.test(id)) break
    const length = version === 2 ? body.getUint16(offset + 3) * 256 + body.getUint8(offset + 5)
      : version === 4 ? syncSafeNumber(body, offset + 4) : body.getUint32(offset + 4)
    const frameFlags = version === 2 ? 0 : body.getUint8(offset + 9)
    const frameStart = offset + headerLength
    offset = frameStart + length
    if (offset > body.byteLength) break
    const field = id === 'TPE1' || id === 'TP1' ? 'artist' : id === 'TIT2' || id === 'TT2' ? 'title' : undefined
    const unsupportedFlags = version === 4 ? 0x4d : 0xe0
    if (!field || !length || length > MAX_TEXT_BYTES || (frameFlags & unsupportedFlags)) continue
    const frame = bytes(body, frameStart, offset)
    const unsynchronized = version === 4 && ((flags & 0x80) !== 0 || (frameFlags & 2) !== 0)
    record(tags, field, id3Text(unsynchronized ? undoUnsynchronization(frame) : frame))
  }
}

async function readId3v1(file: Blob, tags: AudioTags): Promise<void> {
  if (file.size < 128 || (tags.artist && tags.title)) return
  const data = await read(file, file.size - 128, 128)
  if (code(data, 0, 3) !== 'TAG') return
  record(tags, 'title', text(bytes(data, 3, 33), latin1))
  record(tags, 'artist', text(bytes(data, 33, 63), latin1))
}

async function readWave(file: Blob, start: number, end: number, tags: AudioTags, info = false): Promise<void> {
  let offset = start
  for (let count = 0; count < MAX_CONTAINER_CHUNKS && offset + 8 <= end && !(tags.artist && tags.title); count += 1) {
    const header = await read(file, offset, 8)
    const id = code(header, 0)
    const size = header.getUint32(4, true)
    const valueStart = offset + 8
    const valueEnd = valueStart + size
    if (valueEnd > end) break
    offset = valueEnd + size % 2
    if (info) {
      const field = id === 'IART' ? 'artist' : id === 'INAM' ? 'title' : undefined
      if (field && size <= MAX_TEXT_BYTES) record(tags, field, text(bytes(await read(file, valueStart, size), 0)))
    } else if (id === 'LIST' && size >= 4 && code(await read(file, valueStart, 4), 0) === 'INFO') {
      await readWave(file, valueStart + 4, valueEnd, tags, true)
    } else if (id.toLowerCase() === 'id3 ') {
      await readId3(file, valueStart, valueEnd, tags)
    }
  }
}

async function readMp4(file: Blob, start: number, end: number, tags: AudioTags, parent = '', field?: keyof AudioTags): Promise<void> {
  let offset = start
  for (let count = 0; count < MAX_CONTAINER_CHUNKS && offset + 8 <= end && !(tags.artist && tags.title); count += 1) {
    const header = await read(file, offset, Math.min(16, end - offset))
    const id = code(header, 4)
    const size32 = header.getUint32(0)
    const headerLength = size32 === 1 ? 16 : 8
    if (header.byteLength < headerLength) return
    const size = size32 === 1 ? Number(header.getBigUint64(8)) : size32 || end - offset
    const valueStart = offset + headerLength
    const valueEnd = offset + size
    if (size < headerLength || valueEnd > end) return
    offset = valueEnd

    if ((!parent && id === 'moov') || (parent === 'moov' && id === 'udta') || (parent === 'meta' && id === 'ilst')) {
      await readMp4(file, valueStart, valueEnd, tags, id)
    } else if ((parent === 'moov' || parent === 'udta') && id === 'meta') {
      await readMp4(file, valueStart + 4, valueEnd, tags, id)
    } else if (parent === 'ilst' && (id === '©ART' || id === '©nam')) {
      await readMp4(file, valueStart, valueEnd, tags, id, id === '©ART' ? 'artist' : 'title')
    } else if (field && id === 'data' && valueEnd - valueStart >= 8 && valueEnd - valueStart <= MAX_TEXT_BYTES) {
      const value = await read(file, valueStart, valueEnd - valueStart)
      const type = value.getUint32(0) & 0xffffff
      if (type === 1 || type === 2) record(tags, field, text(bytes(value, 8), type === 2 ? new TextDecoder('utf-16be') : utf8))
    }
  }
}

function readOggComments(packet: Uint8Array, tags: AudioTags): void {
  const header = latin1.decode(packet.subarray(0, 8))
  let offset = header === 'OpusTags' ? 8 : header.startsWith('\x03vorbis') ? 7 : 0
  if (!offset || offset + 4 > packet.length) return
  const data = new DataView(packet.buffer, packet.byteOffset, packet.byteLength)
  offset += 4 + data.getUint32(offset, true)
  if (offset + 4 > packet.length) return
  const count = data.getUint32(offset, true)
  offset += 4
  for (let index = 0; index < count && offset + 4 <= packet.length; index += 1) {
    const length = data.getUint32(offset, true)
    offset += 4
    const end = offset + length
    if (end > packet.length) break
    if (length <= MAX_TEXT_BYTES) {
      const comment = text(packet.subarray(offset, end))
      const separator = comment.indexOf('=')
      if (separator > 0) {
        const key = comment.slice(0, separator).toUpperCase()
        record(tags, key === 'ARTIST' ? 'artist' : key === 'TITLE' ? 'title' : undefined, comment.slice(separator + 1).trim())
      }
    }
    offset = end
  }
}

async function readOgg(file: Blob, tags: AudioTags): Promise<void> {
  const limit = Math.min(file.size, MAX_TAG_BYTES)
  const segments: Uint8Array[] = []
  let packetLength = 0
  let packetNumber = 0
  let offset = 0
  for (let count = 0; count < MAX_CONTAINER_CHUNKS && offset + 27 <= limit && packetNumber < 2; count += 1) {
    const header = await read(file, offset, 27)
    if (code(header, 0) !== 'OggS') return
    const count = header.getUint8(26)
    if (offset + 27 + count > limit) return
    const lengths = bytes(await read(file, offset + 27, count), 0)
    const size = lengths.reduce((total, length) => total + length, 0)
    offset += 27 + count
    if (offset + size > limit) return
    const page = bytes(await read(file, offset, size), 0)
    offset += size
    let position = 0
    for (const length of lengths) {
      if (packetNumber === 1) {
        segments.push(page.subarray(position, position + length))
        packetLength += length
      }
      position += length
      if (length === 255) continue
      packetNumber += 1
      if (packetNumber === 2) {
        const packet = new Uint8Array(packetLength)
        let written = 0
        for (const segment of segments) {
          packet.set(segment, written)
          written += segment.length
        }
        readOggComments(packet, tags)
        return
      }
    }
  }
}

function ebmlNumber(data: DataView, offset: number, isSize: boolean): { value: number; length: number } | null {
  if (offset >= data.byteLength) return null
  const first = data.getUint8(offset)
  let marker = 0x80
  let length = 1
  while (marker && !(first & marker)) {
    marker >>= 1
    length += 1
  }
  if (!marker || offset + length > data.byteLength || (!isSize && length > 4)) return null
  let value = isSize ? first & (marker - 1) : first
  let unknown = isSize && value === marker - 1
  for (let index = 1; index < length; index += 1) {
    const byte = data.getUint8(offset + index)
    value = value * 256 + byte
    unknown &&= byte === 255
  }
  return { value: unknown ? Infinity : value, length }
}

async function readWebm(file: Blob, start: number, end: number, tags: AudioTags, parent = 0): Promise<void> {
  let name = ''
  let value = ''
  let offset = start
  for (let count = 0; count < MAX_CONTAINER_CHUNKS && offset + 2 <= end && !(tags.artist && tags.title); count += 1) {
    const header = await read(file, offset, Math.min(12, end - offset))
    const id = ebmlNumber(header, 0, false)
    const size = id && ebmlNumber(header, id.length, true)
    if (!id || !size) return
    const valueStart = offset + id.length + size.length
    const isSegment = id.value === 0x18538067
    const valueEnd = isSegment && size.value === Infinity ? end : valueStart + size.value
    if (valueEnd > end) return
    offset = valueEnd

    if ((!parent && isSegment) || (parent === 0x18538067 && id.value === 0x1254c367) ||
        (parent === 0x1254c367 && id.value === 0x7373) || (parent === 0x7373 && id.value === 0x67c8)) {
      await readWebm(file, valueStart, valueEnd, tags, id.value)
    } else if (parent === 0x67c8 && size.value <= MAX_TEXT_BYTES) {
      if (id.value === 0x45a3) name = text(bytes(await read(file, valueStart, size.value), 0)).toUpperCase()
      if (id.value === 0x4487) value = text(bytes(await read(file, valueStart, size.value), 0))
    }
  }
  record(tags, name === 'ARTIST' ? 'artist' : name === 'TITLE' ? 'title' : undefined, value)
}

export async function readAudioTags(file: Blob): Promise<AudioTags | null> {
  const tags: AudioTags = {}
  try {
    const header = await read(file, 0, 12)
    if (header.byteLength >= 12 && code(header, 0) === 'RIFF' && code(header, 8) === 'WAVE') {
      await readWave(file, 12, Math.min(file.size, 8 + header.getUint32(4, true)), tags)
    } else if (header.byteLength >= 8 && code(header, 4) === 'ftyp') {
      await readMp4(file, 0, file.size, tags)
    } else if (header.byteLength >= 4 && code(header, 0) === 'OggS') {
      await readOgg(file, tags)
    } else if (header.byteLength >= 4 && header.getUint32(0) === 0x1a45dfa3) {
      await readWebm(file, 0, file.size, tags)
    } else {
      await readId3(file, 0, file.size, tags)
      await readId3v1(file, tags)
    }
  } catch {
    // Unreadable tags do not prevent audio editing.
  }
  return tags.artist || tags.title ? tags : null
}
