<?php namespace ewma\handlers\ui\handler\nodes\controllers\main;

class Call extends \Controller
{
    private $node;

    public function __create()
    {
        if ($node = $this->unpackModel('node')) {
            $this->node = $node;

            $this->instance_($this->node->id);
        } else {
            $this->lock();
        }
    }

    public function reload()
    {
        $this->jquery('|')->replace($this->view());

        $this->c('~app:bindBarsClick');
    }

    public function view()
    {
        $v = $this->v('|');

        $node = $this->node;

        $requestsData = ['node' => xpack_model($node)];

        $nodeData = _j($node->data);

        [$pathType, $cpUrl, $ideaUrl, $callTargetFound] = $this->getPathUrlData($nodeData['path']);

        $v->assign([
                       'NODE_ID'        => $node->id,
                       'DISABLED_CLASS' => $node->enabled ? '' : 'disabled',
                       'PATH_TXT'       => $this->c('\std\ui txt:view', [
                           'path'              => '>xhr:updatePath',
                           'data'              => $requestsData,
                           'class'             => 'txt',
                           'title'             => 'Путь к методу',
                           'emptyContent'      => '...',
                           'fitInputToClosest' => '.container',
                           'content'           => $nodeData['path']
                       ]),
                       //
                       'IDEA_URL'       => $ideaUrl
                           ? $this->c('\std\ui tag:view:a', [
                               'attrs'   => [
                                   'href'   => $ideaUrl,
                                   'class'  => 'idea_url link_button',
                                   'hover'  => 'hover',
                                   'target' => $pathType == 'handler' ? '_blank' : '_self'
                               ],
                               'content' => '<i class="icon"></i>'
                           ])
                           : '',
                       'CP_URL'         => $cpUrl
                           ? $this->c('\std\ui tag:view:a', [
                               'attrs'   => [
                                   'href'   => $cpUrl,
                                   'class'  => 'cp_url link_button',
                                   'hover'  => 'hover',
                                   'target' => '_blank'
                               ],
                               'content' => '<i class="icon"></i>'
                           ])
                           : '',
                       //
                       //
                       //
                       'CP'             => $this->c('>cp:view', ['node' => $node])
                   ]);

        if ($node['required']) {
            $v->assign('required');
        }

        $nestedNodes = $node->nested()->orderBy('position')->get();

        foreach ($nestedNodes as $nestedNode) {
            if ($nestedNode->type == 'INPUT') {
                $v->assign('node', [
                    'ID'      => $nestedNode->id,
                    'CONTENT' => $this->c('@input:view', [
                        'node' => $nestedNode
                    ])
                ]);
            }

            if ($nestedNode->type == 'DATA_MODIFIER') {
                $v->assign('node', [
                    'ID'      => $nestedNode->id,
                    'CONTENT' => $this->c('@dataModifier:view', [
                        'node' => $nestedNode
                    ])
                ]);
            }
        }

        if (count($nestedNodes) > 1) {
            $this->c('\std\ui sortable:bind', [
                'selector'       => $this->_selector("|" . $node->id) . " > .nodes",
                'path'           => '>xhr:arrange',
                'items_id_attr'  => 'node_' . $node->id . '_node_id',
                'data'           => $requestsData,
                'plugin_options' => [
                    'axis'     => 'y',
                    'distance' => 15
                ]
            ]);
        }

        $this->css(':\js\jquery\ui icons');

        $this->e('ewma/handlers/nodes/update', ['type' => 'call'])->rebind(':reload');

        return $v;
    }

    private function getPathUrlData($callPath) // double
    {
        if ('#' == substr($callPath, 0, 1)) {
            $handlerSource = substr($callPath, 1);

            if ($handler = handlers()->get($handlerSource)) {
                return [
                    'handler',
                    abs_url('cp/handlers/' . $handler->id),
                    false,
                    true
                ];
            } else {
                return [
                    'handler',
                    false,
                    false,
                    false
                ];
            }
        } else {
            if (false !== strpos($callPath, '|')) {
                [$callPath, $instance] = explode('|', $callPath);
            }

            try {
                $callPath = $this->_p($callPath);

                $node = $this->n($callPath);

                $nodeFilePath = $node->_nodeFilePath(false, 'controllers') . '.php';

                if (file_exists($nodeFilePath)) {
                    $fileContent = (string)read($nodeFilePath);

                    [$path, $method, $args] = array_pad(explode(':', $callPath), 3, null);

                    $methodPos = strpos($fileContent, 'function ' . $method . '(');

                    $line = substr_count(substr($fileContent, 0, $methodPos), "\n") + 1;

                    [$modulePath, $nodePath] = $this->app->paths->separateAbsPath($path);

                    return [
                        'method',
                        abs_url('cp/modules/node/?path=' . $node->_module()->path . ' ' . $nodePath . '&type=controller'),
                        'phpstorm://open/?app=' . $this->app->getAppName() . '&file=' . $nodeFilePath . '&line=' . $line,
                        $line > 1
                    ];
                } else {
                    return [
                        'method',
                        false,
                        false,
                        false
                    ];
                }
            } catch (\Exception $exception) {

            }
        }
    }
}
