// Conversion between the stored definition and the canvas, plus connection rules.
export const toCanvas = (definition) => ({
  nodes: definition.nodes.map((n) => ({ id: n.id, type: 'step', position: n.position, data: { node: n } })),
  edges: definition.edges.map((e) => ({ id: `${e.from}-${e.port}-${e.to}`, source: e.from, sourceHandle: e.port, target: e.to })),
});

export const toDefinition = (nodes, edges) => ({
  version: 1,
  nodes: nodes.map((n) => ({ ...n.data.node, id: n.id, position: { x: Math.round(n.position.x), y: Math.round(n.position.y) } })),
  edges: edges.map((e) => ({ from: e.source, port: e.sourceHandle || 'main', to: e.target })),
});

export function nextId(type, nodes) {
  const base = type.split('.').pop().replace(/[^A-Za-z0-9]/g, '_');
  let i = 1;
  while (nodes.some((n) => n.id === `${base}_${i}`)) i++;
  return `${base}_${i}`;
}

export function canConnect(connection, nodes, edges) {
  const { source, target, sourceHandle } = connection;
  if (!source || !target || source === target) return false;
  if (nodes.find((n) => n.id === target)?.data.node.type.startsWith('trigger.')) return false;
  if (edges.some((e) => e.source === source && e.target === target && (e.sourceHandle || 'main') === (sourceHandle || 'main'))) return false;
  // No loops: the source must not be reachable from the target.
  const seen = new Set();
  const stack = [target];
  while (stack.length) {
    const id = stack.pop();
    if (id === source) return false;
    if (seen.has(id)) continue;
    seen.add(id);
    edges.filter((e) => e.source === id).forEach((e) => stack.push(e.target));
  }
  return true;
}
