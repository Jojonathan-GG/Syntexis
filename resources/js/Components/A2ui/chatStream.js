/**
 * Parses Server-Sent Event frames from the copilot chat stream.
 *
 * Pure and testable: the page keeps the buffer, this turns whatever is
 * complete into events. Frames whose payload is not JSON are dropped, which is
 * what a keep-alive ping looks like.
 */

export function parseFrames(text) {
    if (typeof text !== 'string' || text === '') {
        return [];
    }

    const frames = [];

    // SSE allows CRLF line endings; normalize them so a frame split works for
    // streams produced on any platform.
    text.replace(/\r\n?/g, '\n').split('\n\n').forEach((chunk) => {
        if (chunk.trim() === '') {
            return;
        }

        let event = 'message';
        const dataLines = [];

        chunk.split('\n').forEach((line) => {
            if (line.startsWith('event:')) {
                event = line.slice(6).trim();
            } else if (line.startsWith('data:')) {
                dataLines.push(line.slice(5).trim());
            }
        });

        const data = dataLines.join('\n');

        if (data === '') {
            return;
        }

        try {
            frames.push({ event, payload: JSON.parse(data) });
        } catch {
            // Keep-alive or truncated frame: nothing to render.
        }
    });

    return frames;
}
