(function ($) {
    'use strict';

    $(document).ready(function () {
        if (typeof vis === 'undefined' || typeof seocostmGraphData === 'undefined') return;

        var rawNodes = seocostmGraphData.nodes;
        var rawEdges = seocostmGraphData.edges;

        var nodes = new vis.DataSet(rawNodes);
        var edges = new vis.DataSet(rawEdges);

        var container = document.getElementById('seocostm-network-container');
        if (!container) return;

        var data = { nodes: nodes, edges: edges };
        var options = {
            nodes: {
                shape: 'dot',
                font: { size: 14, color: '#333', strokeWidth: 2, strokeColor: '#fff' },
                borderWidth: 2,
                shadow: { enabled: true, color: 'rgba(0,0,0,0.1)', size: 5, x: 2, y: 2 }
            },
            edges: {
                width: 1,
                color: { color: '#d3d3d3', opacity: 0.6 },
                smooth: { type: 'continuous', roundness: 0.5 },
                arrows: { to: { enabled: true, scaleFactor: 0.5 } }
            },
            physics: {
                stabilization: false,
                barnesHut: { gravitationalConstant: -12000, springConstant: 0.05, damping: 0.09 }
            },
            interaction: { tooltipDelay: 200, hideEdgesOnDrag: true, hover: true }
        };
        var network = new vis.Network(container, data, options);

        // Click Handler - Open Panel
        network.on("click", function (params) {
            if (params.nodes.length > 0) {
                var nodeId = params.nodes[0];
                var nodeData = nodes.get(nodeId);
                var panel = document.getElementById('seocostm-node-panel');

                var tmplData = {
                    id: nodeId,
                    title: nodeData.title,
                    category: nodeData.category,
                    group: nodeData.group,
                    in_links: nodeData.in_links,
                    out_links: nodeData.out_links
                };

                var template = wp.template('seocostm-node-panel');
                panel.innerHTML = template(tmplData);

                panel.style.right = '0px';

                document.getElementById('seocostm-close-node-panel').onclick = function () {
                    panel.style.right = '-450px';
                };
            } else {
                document.getElementById('seocostm-node-panel').style.right = '-450px';
            }
        });

        // Filter Logic
        var filterEl = document.getElementById('seocostm-graph-filter');
        if (filterEl) {
            filterEl.addEventListener('change', function () {
                var mode = this.value;
                var filteredNodes = rawNodes;
                if (mode === 'orphans') filteredNodes = rawNodes.filter(n => n.group === 'orphan');
                if (mode === 'pillars') filteredNodes = rawNodes.filter(n => n.group === 'pillar');

                nodes.clear();
                nodes.add(filteredNodes);
                var currentIds = filteredNodes.map(n => n.id);
                var filteredEdges = rawEdges.filter(e => currentIds.includes(e.from) && currentIds.includes(e.to));
                edges.clear();
                edges.add(filteredEdges);
                network.fit();
            });
        }
    });

})(jQuery);
