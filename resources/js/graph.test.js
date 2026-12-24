import { describe, expect, it } from 'vitest';
import { canConnect, nextId, toCanvas, toDefinition } from './graph';

const node = (id, type = 'data.text') => ({ id, type, name: '', config: {}, position: { x: 1, y: 2 } });
const definition = { version: 1, nodes: [node('t', 'trigger.manual'), node('a'), node('b')], edges: [{ from: 't', port: 'main', to: 'a' }, { from: 'a', port: 'main', to: 'b' }] };

describe('graph', () => {
  const { nodes, edges } = toCanvas(definition);

  it('converts to the canvas and back without losing anything', () => {
    expect(toDefinition(nodes, edges)).toEqual(definition);
  });

  it('refuses loops, self links, duplicates and links into a trigger', () => {
    expect(canConnect({ source: 'b', target: 'a' }, nodes, edges)).toBe(false);
    expect(canConnect({ source: 'a', target: 'a' }, nodes, edges)).toBe(false);
    expect(canConnect({ source: 't', target: 'a', sourceHandle: 'main' }, nodes, edges)).toBe(false);
    expect(canConnect({ source: 'a', target: 't' }, nodes, edges)).toBe(false);
    expect(canConnect({ source: 't', target: 'b', sourceHandle: 'main' }, nodes, edges)).toBe(true);
  });

  it('gives new nodes a free id', () => {
    expect(nextId('data.text', [{ id: 'text_1' }])).toBe('text_2');
  });
});
