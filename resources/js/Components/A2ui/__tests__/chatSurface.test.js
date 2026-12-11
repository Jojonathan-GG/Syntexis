import { describe, expect, it } from 'vitest';
import { parseFrames } from '../chatStream.js';

describe('chatStream', () => {
    it('parses a surface frame and keeps its payload', () => {
        const frames = parseFrames(
            'event: surface\ndata: {"surface":{"id":"chat:1","tree":{},"data":{},"bindings":{},"catalog_version":1}}\n\n',
        );

        expect(frames).toHaveLength(1);
        expect(frames[0].event).toBe('surface');
        expect(frames[0].payload.surface.id).toBe('chat:1');
    });

    it('leaves token frames unchanged', () => {
        const frames = parseFrames('event: token\ndata: {"delta":"hi"}\n\n');

        expect(frames[0]).toEqual({ event: 'token', payload: { delta: 'hi' } });
    });

    it('parses several frames in one chunk', () => {
        const frames = parseFrames('event: token\ndata: {"delta":"a"}\n\nevent: token\ndata: {"delta":"b"}\n\n');

        expect(frames.map((frame) => frame.payload.delta)).toEqual(['a', 'b']);
    });

    it('parses CRLF-framed frames as well as LF-framed ones', () => {
        const frames = parseFrames('event: token\r\ndata: {"delta":"a"}\r\n\r\nevent: token\r\ndata: {"delta":"b"}\r\n\r\n');

        expect(frames.map((frame) => frame.payload.delta)).toEqual(['a', 'b']);
    });

    it('drops frames whose data is not JSON', () => {
        expect(parseFrames('event: token\ndata: keep-alive\n\n')).toEqual([]);
    });
});
